<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAddress;
use App\Models\ClientContact;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\ExternalReference;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\JobTask;
use App\Models\JobTaskAllocation;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\PayrollPeriod;
use App\Models\Task;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Timesheets\TimesheetPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use ZipArchive;

/**
 * Imports a WorkflowMax by BlueRock organisation export. The import can run again on the same
 * organisation: records already imported (or created by the earlier core-only import) are matched
 * by their WorkflowMax ID, client name, job number or task name, and only missing data is added.
 * Existing values are never overwritten, except by a resync from the API: WorkflowMax stays the source of truth until the
 * switch-over, so records an earlier import linked to it take its current values, and invoices, payments and time follow it.
 */
class WorkflowMaxImport
{
    public const SOURCE = 'workflowmax';

    /** Files the import cannot run without, with the columns it needs. */
    private const REQUIRED = [
        'clients' => ['Id', 'Name'],
        'job_statuses' => ['Id', 'Name'],
        'jobs' => ['Id', 'Name', 'Job No', 'Client', 'Status'],
        'tasks' => ['Id', 'Name', 'Billable Rate'],
        'job_tasks' => ['Id', 'Job Id', 'Task Id', 'Label', 'Custom Rate', 'Estimated Minutes', 'Billable', 'Completed'],
    ];

    /** Further files read when present. Files keyed false hold rows without a unique Id. */
    private const OPTIONAL = [
        'staff' => [['Id', 'Email'], true],
        'client_addresses' => [['Id', 'Client Id', 'Type'], true],
        'contacts' => [['Id', 'Name'], true],
        'client_contact' => [['Client Id', 'Contact Id'], false],
        'custom_fields' => [['Id', 'Name', 'Type'], true],
        'client_custom_field_values' => [['Custom Field Id', 'Client ID', 'Value'], false],
        'job_custom_field_values' => [['Custom Field Id', 'Job ID', 'Value'], false],
        'job_categories' => [['Id', 'Name'], true],
        'job_phases' => [['Id', 'Job Id', 'Name'], true],
        'job_staff' => [['Organization User Id', 'Job Id'], false],
        'job_task_staff' => [['Organization User Id', 'Job Task Id', 'Allocated Minutes'], false],
        'job_notes' => [['Job Id', 'Title', 'Note', 'Created At'], false],
        'job_costs' => [['Description', 'Date', 'Unit Cost', 'Unit Price', 'Billable', 'Quantity', 'Job Id'], false],
        'invoices' => [['Id', 'Client Id', 'Invoice Number', 'Invoice Date', 'Invoice Due Date', 'Is Cancelled', 'Invoice Mode', 'Approved Amount', 'Approved Amount Tax'], true],
        'invoice_job' => [['Invoice Id', 'Job Id'], false],
        'invoice_task' => [['Invoice Id', 'Task Id', 'Final Amount', 'Tax Rate1', 'Job Task Id'], false],
        'invoice_costs' => [['Invoice ID', 'Invoice Cost Description', 'Final Amount', 'Tax Rate1'], false],
        'payments' => [['Invoice ID', 'Date', 'Amount'], false],
        'job_timesheets' => [['Id', 'Task Name', 'Staff', 'Date (DD/MM/YYYY)', 'Time (Duration)', 'Note', 'Billable'], true],
    ];

    /** Exported files with nothing for WorkflowCraft to hold: lead stages configure a feature it does not have. */
    private const NOT_APPLICABLE = ['lead_stages'];

    private const STATES = ['active' => 'active', 'in progress' => 'active', 'on hold' => 'on_hold', 'completed' => 'completed', 'cancelled' => 'cancelled'];

    private array $refs = [];

    private array $counts = [];

    private array $warnings = [];

    private array $staff = [];

    /** @var array<string, int|null> WorkflowMax staff ID → chosen member ID, or null to skip */
    private array $mapping = [];

    private array $staffSummary = [];

    private ?array $timesheetRows = null;

    private ?string $unusablePassword = null;

    /** @var array<string, list<int>> records this run created, by kind, so matching never mistakes them for earlier imports */
    private array $created = [];

    private int $importer;

    /** Whether this run is a resync from the API, where linked records take WorkflowMax's current values. */
    private bool $sync = false;

    /** @return array{0: array<string, array>, 1: int} the tables, and how many CSV files were not recognised */
    public function read(string $path): array
    {
        $columns = self::REQUIRED;
        foreach (self::OPTIONAL as $table => [$required]) {
            $columns[$table] = $required;
        }
        [$tables, $unknown] = $this->readArchive($path, $columns, array_keys(self::OPTIONAL), array_map(fn ($spec) => $spec[1], self::OPTIONAL));

        return [$tables, $unknown];
    }

    /**
     * @param  list<string>  $optional  tables that may be absent
     * @param  array<string, bool>  $keyed  false for tables whose rows have no unique Id
     */
    public function readArchive(string $path, array $columns, array $optional = [], array $keyed = []): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Choose a valid WorkflowMax ZIP export.');
        }

        $tables = [];
        $unknown = 0;
        try {
            if ($zip->numFiles > 200) {
                throw new InvalidArgumentException('The archive contains too many files.');
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $file = $zip->statIndex($index);
                $name = basename($file['name']);
                if (! str_ends_with($name, '.csv')) {
                    continue;
                }

                $table = substr($name, 0, -4);
                if (! isset($columns[$table])) {
                    if (! in_array($table, self::NOT_APPLICABLE, true)) {
                        $unknown++;
                    }
                    continue;
                }

                if (isset($tables[$table]) || $file['size'] > 10 * 1024 * 1024) {
                    throw new InvalidArgumentException("The archive contains a duplicate or oversized {$table}.csv.");
                }

                $stream = $zip->getStreamIndex($index);
                if (! is_resource($stream)) {
                    throw new InvalidArgumentException("Could not open {$table}.csv.");
                }

                try {
                    $tables[$table] = $this->readTable($table, $columns[$table], $stream, $keyed[$table] ?? true);
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }

        $missing = array_diff(array_keys($columns), array_keys($tables), $optional);
        if ($missing) {
            throw new InvalidArgumentException('Missing CSV files: '.implode(', ', $missing).'.');
        }
        foreach ($optional as $table) {
            $tables[$table] ??= [];
        }

        return [$tables, $unknown];
    }

    public function canImport(): bool
    {
        return Organisation::current()->name !== null;
    }

    /** Run the import and roll it back, returning exactly what an import would do. */
    /** @param array<string, int|string|null> $mapping WorkflowMax staff ID → member ID ('' skips that person) */
    public function preview(array $tables, User $importer, array $mapping = []): array
    {
        DB::beginTransaction();
        try {
            return $this->run($tables, $importer, $mapping);
        } finally {
            DB::rollBack();
        }
    }

    public function store(array $tables, User $importer, array $mapping = []): array
    {
        return DB::transaction(fn () => $this->run($tables, $importer, $mapping));
    }

    private function run(array $tables, User $importer, array $mapping = []): array
    {
        $members = User::everInCurrentOrganisation()->pluck('id')->flip();
        $this->mapping = [];
        foreach ($mapping as $sourceId => $choice) {
            $choice = (string) ($choice ?? '');
            if ($choice === 'create') {
                $this->mapping[(string) $sourceId] = 'create';
            } elseif ($choice === '' || $choice === 'skip') {
                $this->mapping[(string) $sourceId] = 'skip';
            } elseif (ctype_digit($choice) && $members->has((int) $choice)) {
                $this->mapping[(string) $sourceId] = (int) $choice;
            } else {
                throw new InvalidArgumentException('Choose staff from this organisation’s members.');
            }
        }
        $this->staffSummary = [];
        $organisation = Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
        if ($organisation->name === null) {
            throw new InvalidArgumentException('Name the organisation before importing.');
        }

        $this->importer = $importer->id;
        $this->counts = $this->warnings = [];
        $this->refs = [];
        foreach (ExternalReference::where('source', self::SOURCE)->get(['source_type', 'source_id', 'model_id']) as $ref) {
            $this->refs[$ref->source_type][$ref->source_id] = $ref->model_id;
        }

        $this->timesheetRows = $tables['api_time'] ?? $tables['job_timesheets'];
        $this->sync = isset($tables['api_time']);
        $this->created = [];
        $this->importStaff($tables['staff']);
        $fields = $this->importCustomFields($tables['custom_fields']);
        $clients = $this->importClients($tables['clients']);
        $this->importAddresses($tables['client_addresses'], $clients);
        $contacts = $this->importContacts($tables['contacts'], $tables['client_contact'], $clients);
        $tasks = $this->importTasks($tables['tasks']);
        $jobs = $this->importJobs($tables, $clients, $contacts);
        $assignments = $this->importJobTasks($tables['job_tasks'], $jobs, $tasks);
        $this->importTeams($tables['job_staff'], $tables['job_task_staff'], $jobs, $assignments);
        $this->importNotes($tables['job_notes'], $jobs);
        $this->importCustomValues($fields, $tables['client_custom_field_values'], 'Client ID', $clients, 'client');
        $this->importCustomValues($fields, $tables['job_custom_field_values'], 'Job ID', $jobs, 'job');
        $invoices = $this->importInvoices($tables, $clients, $jobs, $assignments, $tasks);
        $this->importCosts($tables['job_costs'], $tables['invoice_costs'], $jobs, $invoices);
        if (isset($tables['api_time'])) {
            $this->importApiTime($tables['api_time'], $assignments, $invoices);
        } else {
            $this->importTime($tables['job_timesheets'], $tables['job_tasks'], $assignments);
        }

        $organisation->workflowmax_imported_at ??= now();
        $organisation->save();

        return ['counts' => $this->counts, 'warnings' => array_values(array_unique($this->warnings)), 'staff' => $this->staffSummary,
            'members' => User::everInCurrentOrganisation()->orderBy('name')->get(['id', 'name', 'email'])->map(fn (User $user) => ['id' => $user->id, 'label' => $user->name.' ('.$user->email.')'])->all()];
    }

    private function importStaff(array $rows): void
    {
        $members = User::everInCurrentOrganisation()->get(['id', 'email', 'name']);
        $byEmail = $members->keyBy(fn (User $user) => mb_strtolower($user->email));
        $byId = $members->keyBy('id');
        $entries = [];
        foreach ($this->timesheetRows ?? [] as $row) {
            $entries[$row['Staff']] = ($entries[$row['Staff']] ?? 0) + 1;
        }
        foreach ($rows as $id => $row) {
            $id = (string) $id;
            $email = trim($row['Email']);
            $name = trim(($row['First Name'] ?? '').' '.($row['Last Name'] ?? '')) ?: $email;
            $working = $this->flag($row['Is Currently Working'] ?? '1', false) && trim($row['Deleted At'] ?? '') === '';
            $problem = null;
            $created = false;
            // A choice made on the import page wins, then a choice saved by an earlier import, then a matching email.
            $choice = $this->mapping[$id] ?? null;
            if ($choice === 'create') {
                [$user, $problem, $created] = $this->createStaff($row, $name, $email, $working, $byEmail);
                $how = $created ? 'created' : ($user ? 'email' : 'unmatched');
            } elseif (is_int($choice)) {
                $user = $byId->get($choice);
                $how = 'chosen';
            } elseif (array_key_exists($id, $this->mapping)) {
                $user = null;
                $how = 'skipped';
            } elseif (isset($this->refs['staff'][$id]) && $byId->has($this->refs['staff'][$id])) {
                $user = $byId->get($this->refs['staff'][$id]);
                $how = 'saved';
            } else {
                $user = $byEmail->get(mb_strtolower($email));
                $how = $user ? 'email' : 'unmatched';
            }
            $this->staffSummary[] = [
                'source_id' => $id, 'name' => $name, 'email' => $email, 'entries' => $entries[$id] ?? 0, 'working' => $working,
                'action' => $choice === 'create' && ! $problem ? 'create' : ($user ? 'assign' : 'skip'),
                'user_id' => $created ? null : $user?->id, 'how' => $how, 'problem' => $problem,
            ];
            if (! $user) {
                $this->count('staff', 'skipped');
                if ($problem) {
                    $this->warnings[] = "{$name}: {$problem}";
                } elseif ($how === 'unmatched') {
                    $this->warnings[] = 'Some WorkflowMax staff do not match a member. Assign or create them in the staff list; until then their time, team places and allocations are skipped.';
                } elseif (isset($this->refs['staff'][$id])) {
                    ExternalReference::where('source', self::SOURCE)->where('source_type', 'staff')->where('source_id', $id)->delete();
                    unset($this->refs['staff'][$id]);
                }
                continue;
            }
            $this->link('staff', $id, $user);
            $this->staff[$id] = ['id' => $user->id, 'name' => $name];
            if ($created) {
                $this->count('staff', 'created');
                continue;
            }
            $rate = $this->decimal($row['Base Rate'] ?? '');
            $membership = OrganisationMembership::where('organisation_id', Organisation::currentId())->where('user_id', $user->id)->first();
            if ($membership && $rate !== null && (float) $membership->base_pay_rate === 0.0 && (float) $rate > 0) {
                $membership->update(['base_pay_rate' => $rate]);
                $this->count('staff', 'updated');
            } else {
                $this->count('staff', 'matched');
            }
        }
    }

    /**
     * Create a staff account and membership for a WorkflowMax staff member. They set a password with
     * "Forgot password". People WorkflowMax lists as no longer working are added with access suspended.
     *
     * @return array{0: ?User, 1: ?string, 2: bool} the user, a reason it could not be created, and whether it was created
     */
    private function createStaff(array $row, string $name, string $email, bool $working, $byEmail): array
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            return [null, 'WorkflowMax has no valid email address for them, so no account can be created. Assign them to a member instead.', false];
        }
        if ($member = $byEmail->get(mb_strtolower($email))) {
            return [$member, null, false];
        }
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
            return [null, 'An account with this email already belongs to another organisation. Invite it from the team page, then assign them here.', false];
        }

        // Nobody knows this password; staff set their own with "Forgot password". Hashing one random secret per
        // run, not one per person, keeps imports of hundreds of staff within PHP's time limit.
        $this->unusablePassword ??= Hash::make(Str::random(64));
        $user = new User(['name' => mb_substr($name, 0, 255), 'email' => $email, 'password' => $this->unusablePassword]);
        $user->role = 'staff';
        $user->is_active = true;
        $user->save();
        $rate = $this->decimal($row['Base Rate'] ?? '');
        $user->memberships()->create([
            'organisation_id' => Organisation::currentId(), 'role' => 'staff', 'base_pay_rate' => $rate !== null && (float) $rate > 0 ? $rate : 0,
            'accepted_at' => now(), 'suspended_at' => $working ? null : now(),
        ]);

        return [$user, null, true];
    }

    private function importCustomFields(array $rows): array
    {
        $map = [];
        foreach ($rows as $id => $row) {
            $field = $this->find('custom_field', $id, fn () => CustomField::where('name', $row['Name'])->first());
            $attributes = [
                'name' => $this->text($row['Name']), 'type' => $this->text($row['Type'], 50),
                'options' => array_values(array_filter(array_map('trim', preg_split('/\R|,/', $row['Dropdown List Options'] ?? '') ?: []))) ?: null,
                'for_clients' => $this->flag($row['Usage - Client'] ?? '0'), 'for_jobs' => $this->flag($row['Usage - Job'] ?? '0'),
            ];
            $map[$id] = $this->save('custom_fields', 'custom_field', $id, $field, CustomField::class, $attributes)->id;
        }

        return $map;
    }

    private function importClients(array $rows): array
    {
        $map = [];
        $names = [];
        foreach ($rows as $id => $row) {
            $name = $this->text($row['Name']);
            $key = mb_strtolower($name);
            if (isset($names[$key])) {
                throw new InvalidArgumentException('The export contains duplicate client names.');
            }
            $names[$key] = true;
            $client = $this->find('client', $id, fn () => Client::whereRaw('LOWER(name) = ?', [$key])->first());
            $details = $this->details($row, [
                'First Name', 'Last Name', 'Other Name', 'Fax', 'Referral Source', 'Branch/CAC/ICA #', 'Balance Date', 'VAT Number',
                'Company Number', 'IRD Number', 'NZBN', 'Tax Number', 'Business Structure', 'Client Type', 'Year End Date',
            ]);
            if (($row['Zero Rated GST'] ?? '') !== '') {
                $details['Zero-rated GST'] = $this->flag($row['Zero Rated GST']) ? 'Yes' : 'No';
            }
            foreach (['Client Manager', 'Job Manager'] as $role) {
                if (isset($this->staff[$row[$role] ?? ''])) {
                    $details[$role] = $this->staff[$row[$role]]['name'];
                }
            }
            // TFNs are deliberately not imported: WorkflowCraft has no use for them and they are sensitive.
            $map[$id] = $this->save('clients', 'client', $id, $client, Client::class, [
                'name' => $name, 'email' => $this->optional($row['Email'] ?? ''), 'phone' => $this->optional($row['Phone'] ?? '', 100),
                'website' => $this->optional($row['Website'] ?? ''), 'abn' => $this->digits($row['ABN/WPN'] ?? ''), 'acn' => $this->digits($row['ACN'] ?? ''),
                'details' => $details ?: null,
            ])->id;
        }

        return $map;
    }

    private function importAddresses(array $rows, array $clients): void
    {
        foreach ($rows as $id => $row) {
            if (! isset($clients[$row['Client Id']])) {
                $this->count('client_addresses', 'skipped');
                $this->warnings[] = 'Some client addresses belong to clients that are not in the export, so they were skipped.';
                continue;
            }
            $type = Str::lower($this->text($row['Type'], 30));
            $address = $this->find('client_address', $id, fn () => ClientAddress::where('client_id', $clients[$row['Client Id']])->where('type', $type)
                ->whereNotIn('id', $this->created['client_address'] ?? [])->first());
            $address = $this->save('client_addresses', 'client_address', $id, $address, ClientAddress::class, [
                'client_id' => $clients[$row['Client Id']], 'type' => $type,
                'line1' => $this->optional($row['Address/Mailing Line 1'] ?? ''), 'city' => $this->optional($row['Address/Mailing City'] ?? ''),
                'state' => $this->optional($row['Address/Mailing State'] ?? '', 100), 'postcode' => $this->optional($row['Address/Mailing Postcode'] ?? '', 20),
                'country' => $this->optional($row['Address/Mailing Country'] ?? '', 100),
            ]);
            if ($address->wasRecentlyCreated) {
                $this->created['client_address'][] = $address->id;
            }
        }
    }

    private function importContacts(array $rows, array $links, array $clients): array
    {
        $clientOf = [];
        foreach ($links as $link) {
            $clientOf[$link['Contact Id']] ??= $clients[$link['Client Id']] ?? null;
        }
        $map = [];
        foreach ($rows as $id => $row) {
            if (empty($clientOf[$id])) {
                $this->count('contacts', 'skipped');
                continue;
            }
            $name = $this->optional($row['Name']) ?? trim(($row['First Name'] ?? '').' '.($row['Last Name'] ?? ''));
            $contact = $this->find('contact', $id, fn () => ClientContact::where('client_id', $clientOf[$id])->where('name', trim($name))
                ->whereNotIn('id', $this->created['contact'] ?? [])->first());
            $contact = $this->save('contacts', 'contact', $id, $contact, ClientContact::class, [
                'client_id' => $clientOf[$id], 'name' => $this->text($name), 'first_name' => $this->optional($row['First Name'] ?? ''),
                'last_name' => $this->optional($row['Last Name'] ?? ''), 'position' => $this->optional($row['Position'] ?? ''),
                'salutation' => $this->optional($row['Salutation'] ?? ''), 'addressee' => $this->optional($row['Addressee'] ?? ''),
                'phone' => $this->optional($row['Phone'] ?? '', 100), 'mobile' => $this->optional($row['Mobile'] ?? '', 100),
                'email' => $this->optional($row['Email'] ?? ''),
            ]);
            if ($contact->wasRecentlyCreated) {
                $this->created['contact'][] = $contact->id;
            }
            $map[$id] = $contact->id;
        }

        return $map;
    }

    private function importTasks(array $rows): array
    {
        $map = [];
        $keys = array_map(fn ($row) => mb_strtolower(trim($row['Name'])), $rows);
        if (count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException('The export contains duplicate task names.');
        }
        foreach ($rows as $id => $row) {
            $name = $this->text($row['Name']);
            $task = $this->find('task', $id, fn () => Task::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first());
            $details = $this->details($row, ['Description', 'Income Account', 'Export Code', 'SalesTax1', 'SalesTax2']);
            if (($cost = $this->decimal($row['Base Rate'] ?? '')) !== null && (float) $cost > 0) {
                $details['Cost rate'] = $cost;
            }
            $map[$id] = $this->save('tasks', 'task', $id, $task, Task::class, [
                'name' => $name, 'default_billable_rate' => $this->decimal($row['Billable Rate']) ?? '0', 'details' => $details ?: null,
            ])->id;
        }

        return $map;
    }

    private function importJobs(array $tables, array $clients, array $contacts): array
    {
        $categories = array_map(fn ($row) => $row['Name'], $tables['job_categories']);
        $phases = [];
        foreach ($tables['job_phases'] as $row) {
            $phases[$row['Job Id']][] = trim($row['Name'].(($row['Description'] ?? '') !== '' ? ' – '.$row['Description'] : ''));
        }
        $map = [];
        $numbers = [];
        foreach ($tables['jobs'] as $id => $row) {
            $number = $this->text($row['Job No'], 50);
            if (isset($numbers[mb_strtolower($number)])) {
                throw new InvalidArgumentException('The export contains duplicate job numbers.');
            }
            $numbers[mb_strtolower($number)] = true;
            $job = $this->find('job', $id, fn () => WorkJob::where('job_number', $number)->first());
            $status = strtolower($tables['job_statuses'][$row['Status']]['Name'] ?? '');
            if (! $job && (! isset($clients[$row['Client']]) || ! isset(self::STATES[$status]))) {
                throw new InvalidArgumentException("Job {$number} refers to a missing client or an unsupported job status.");
            }

            $details = [];
            if (isset($this->staff[$row['Client Manager'] ?? ''])) {
                $details['Client manager'] = $this->staff[$row['Client Manager']]['name'];
            }
            if (($row['Priority'] ?? '') !== '') {
                $details['Priority'] = $this->value($row['Priority']);
            }
            if ($this->flag($row['Exclude from Estimated Billings'] ?? '0', false)) {
                $details['Excluded from estimated billings'] = 'Yes';
            }
            if (! empty($phases[$id])) {
                $details['Phases'] = implode('; ', $phases[$id]);
            }
            $budget = $this->decimal($row['Budget'] ?? '');
            $map[$id] = $this->save('jobs', 'job', $id, $job, WorkJob::class, [
                'job_number' => $number, 'name' => $this->text($row['Name']), 'client_id' => $clients[$row['Client']] ?? $job?->client_id,
                'state' => self::STATES[$status] ?? $job?->state, 'description' => $this->optional($row['Description'] ?? '', 20000),
                'client_order_number' => $this->optional($row['Client Order Number'] ?? ''),
                'category' => isset($categories[$row['Category'] ?? '']) ? $this->text($categories[$row['Category']]) : null,
                'start_date' => $this->date($row['Start Date (DD/MM/YYYY)'] ?? ''), 'due_date' => $this->date($row['Due Date (DD/MM/YYYY)'] ?? ''),
                'completed_at' => $this->dateTime($row['Completed Date (DD/MM/YYYY)'] ?? ''), 'contact_id' => $contacts[$row['Contact'] ?? ''] ?? null,
                'manager_id' => $this->staff[$row['Job Manager'] ?? '']['id'] ?? null,
                'budget_amount' => $budget !== null && (float) $budget > 0 ? $budget : null, 'details' => $details ?: null,
            ])->id;
        }

        return $map;
    }

    private function importJobTasks(array $rows, array $jobs, array $tasks): array
    {
        $map = [];
        foreach ($rows as $id => $row) {
            if (! isset($jobs[$row['Job Id']], $tasks[$row['Task Id']])) {
                throw new InvalidArgumentException('A job assignment refers to a missing job or task.');
            }
            $label = $row['Label'] === '' ? null : $this->text($row['Label']);
            $assignment = $this->find('job_task', $id, function () use ($row, $jobs, $tasks, $label) {
                $matches = JobTask::where('work_job_id', $jobs[$row['Job Id']])->where('task_id', $tasks[$row['Task Id']])
                    ->where(fn ($query) => $label === null ? $query->whereNull('label')->orWhere('label', '') : $query->where('label', $label))->get();

                return $matches->count() === 1 ? $matches->first() : null;
            });
            $minutes = $this->decimal($row['Estimated Minutes']);
            $attributes = [
                'task_id' => $tasks[$row['Task Id']], 'label' => $label, 'description' => $this->optional($row['Description Text'] ?? '', 20000),
                'estimated_hours' => $minutes === null || (float) $minutes === 0.0 ? null : round((float) $minutes / 60, 2),
                'override_billable_rate' => $this->decimal($row['Custom Rate']), 'is_billable' => $this->flag($row['Billable']),
                'is_complete' => $this->flag($row['Completed']),
            ];
            if ($assignment) {
                $map[$id] = $this->save('job_tasks', 'job_task', $id, $assignment, JobTask::class, $attributes)->id;
            } else {
                $created = WorkJob::findOrFail($jobs[$row['Job Id']])->jobTasks()->create($attributes);
                $this->link('job_task', $id, $created);
                $this->count('job_tasks', 'created');
                $map[$id] = $created->id;
            }
        }

        return $map;
    }

    private function importTeams(array $teams, array $allocations, array $jobs, array $assignments): void
    {
        foreach ($teams as $row) {
            $user = $this->staff[$row['Organization User Id']]['id'] ?? null;
            if (! $user || ! isset($jobs[$row['Job Id']])) {
                $this->count('job_staff', 'skipped');
                continue;
            }
            $exists = DB::table('job_staff')->where('work_job_id', $jobs[$row['Job Id']])->where('user_id', $user)->exists();
            if (! $exists) {
                $rate = $this->decimal($row['Custom Rate'] ?? '');
                DB::table('job_staff')->insert(['work_job_id' => $jobs[$row['Job Id']], 'user_id' => $user,
                    'custom_rate' => $rate !== null && (float) $rate > 0 ? $rate : null, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->count('job_staff', $exists ? 'matched' : 'created');
        }
        foreach ($allocations as $row) {
            $user = $this->staff[$row['Organization User Id']]['id'] ?? null;
            if (! $user || ! isset($assignments[$row['Job Task Id']])) {
                $this->count('allocations', 'skipped');
                continue;
            }
            $allocation = JobTaskAllocation::firstOrCreate(['job_task_id' => $assignments[$row['Job Task Id']], 'user_id' => $user],
                ['allocated_minutes' => (int) ($this->decimal($row['Allocated Minutes']) ?? 0)]);
            $this->count('allocations', $allocation->wasRecentlyCreated ? 'created' : 'matched');
        }
    }

    private function importNotes(array $rows, array $jobs): void
    {
        foreach ($rows as $row) {
            if (! isset($jobs[$row['Job Id']])) {
                $this->count('notes', 'skipped');
                continue;
            }
            $source = hash('sha256', $row['Job Id']."\n".$row['Created At']."\n".$row['Title']."\n".$row['Note']);
            if (isset($this->refs['job_note'][$source])) {
                $this->count('notes', 'matched');
                continue;
            }
            $text = trim(($row['Title'] !== '' ? $row['Title']."\n\n" : '').$row['Note']);
            $job = WorkJob::findOrFail($jobs[$row['Job Id']]);
            // An export and the API word the date differently, so a note already on the job is matched by its text.
            $existing = $job->updates()->where('note', mb_substr($text !== '' ? $text : '(Empty note)', 0, 20000))->whereNotIn('id', $this->created['job_note'] ?? [])->first();
            if ($existing) {
                $this->link('job_note', $source, $existing);
                $this->count('notes', 'matched');
                continue;
            }
            $update = $job->updates()->make([
                'user_id' => $this->staff[$row['Organization User Id'] ?? '']['id'] ?? $this->importer,
                'note' => mb_substr($text !== '' ? $text : '(Empty note)', 0, 20000),
            ]);
            $update->created_at = $this->dateTime($row['Created At']) ?? now();
            $update->save();
            $this->link('job_note', $source, $update);
            $this->created['job_note'][] = $update->id;
            $this->count('notes', 'created');
        }
    }

    private function importCustomValues(array $fields, array $rows, string $column, array $targets, string $type): void
    {
        foreach ($rows as $row) {
            if ($row['Value'] === '') {
                continue;
            }
            if (! isset($fields[$row['Custom Field Id']], $targets[$row[$column]])) {
                $this->count('custom_values', 'skipped');
                $this->warnings[] = 'Some custom field values belong to clients or jobs that are not in the export, so they were skipped.';
                continue;
            }
            $value = CustomFieldValue::firstOrNew(['custom_field_id' => $fields[$row['Custom Field Id']], 'model_type' => $type, 'model_id' => $targets[$row[$column]]]);
            if ($value->exists && $value->value !== null && $value->value !== '') {
                $this->count('custom_values', 'matched');
                continue;
            }
            $value->value = mb_substr($row['Value'], 0, 20000);
            $value->save();
            $this->count('custom_values', 'created');
        }
    }

    private function importInvoices(array $tables, array $clients, array $jobs, array $assignments, array $tasks): array
    {
        $jobOf = [];
        foreach ($tables['invoice_job'] as $row) {
            $jobOf[$row['Invoice Id']] ??= $jobs[$row['Job Id']] ?? null;
        }
        $lines = [];
        foreach ($tables['invoice_task'] as $row) {
            $lines[$row['Invoice Id']][] = ['task', $row];
        }
        foreach ($tables['invoice_costs'] as $row) {
            $lines[$row['Invoice ID']][] = ['cost', $row];
        }
        $payments = [];
        foreach ($tables['payments'] as $row) {
            $payments[$row['Invoice ID']][] = $row;
        }
        $taskNames = Task::whereIn('id', $tasks)->pluck('name', 'id');
        $jobTaskLabels = JobTask::whereIn('id', $assignments)->with('task')->get()->keyBy('id');
        $organisationName = Organisation::current()->name;
        $clientNames = Client::whereIn('id', $clients)->pluck('name', 'id');

        $map = [];
        foreach ($tables['invoices'] as $id => $row) {
            $draft = strcasecmp($row['Invoice Number'], 'Draft') === 0;
            $reference = $draft ? null : $this->text($row['Invoice Number'], 50);
            $linked = isset($this->refs['invoice'][$id]);
            $invoice = $this->find('invoice', $id, fn () => $reference ? Invoice::where('reference', $reference)->first() : null);
            if ($invoice) {
                $map[$id] = $invoice->id;
                $synced = $this->sync && $linked && $this->syncInvoice($invoice, $row, $lines[$id] ?? [], $payments[$id] ?? [], $assignments, $tasks, $jobTaskLabels, $taskNames);
                $this->link('invoice', $id, $invoice);
                $this->count('invoices', $synced ? 'updated' : 'matched');
                continue;
            }

            $paid = BigDecimal::zero();
            $lastPayment = null;
            foreach ($payments[$id] ?? [] as $payment) {
                $paid = $paid->plus($this->decimal($payment['Amount']) ?? '0');
                $lastPayment = max($lastPayment, $this->date($payment['Date']));
            }
            $subtotal = BigDecimal::of($this->decimal($row['Approved Amount']) ?? '0');
            $tax = BigDecimal::of($this->decimal($row['Approved Amount Tax']) ?? '0');
            $total = $subtotal->plus($tax);
            $status = match (true) {
                $this->flag($row['Is Cancelled']) => 'void',
                $draft => 'draft',
                $total->isPositive() && $paid->isGreaterThanOrEqualTo($total) => 'paid',
                default => 'approved',
            };
            $invoiceDate = $this->date($row['Invoice Date']) ?? throw new InvalidArgumentException('An invoice has no invoice date.');
            $mode = $this->value($row['Invoice Mode']);

            $invoice = new Invoice([
                'work_job_id' => $jobOf[$id] ?? null, 'created_by' => $this->importer, 'request_key' => (string) Str::uuid(),
                'reference' => $reference, 'number' => $draft ? (int) Invoice::max('number') + 1 : null,
                'description' => $this->optional($row['Invoice Description'] ?? '', 20000),
                'client_name' => $clientNames[$clients[$row['Client Id']] ?? 0] ?? 'Unknown client', 'organisation_name' => $organisationName,
                'mode' => strcasecmp($mode, 'Actual') === 0 ? 'actual' : 'fixed', 'status' => $status,
                'invoice_date' => $invoiceDate, 'due_date' => $this->date($row['Invoice Due Date']) ?? $invoiceDate,
                'gst_cents' => $draft ? null : $this->cents((string) $tax),
                'approved_by' => in_array($status, ['approved', 'paid'], true) ? $this->importer : null,
                'approved_at' => in_array($status, ['approved', 'paid'], true) ? $invoiceDate : null,
                'paid_at' => $status === 'paid' ? $lastPayment : null, 'voided_at' => $status === 'void' ? $invoiceDate : null,
            ]);
            $invoice->save();

            $this->createLines($invoice, $row, $lines[$id] ?? [], $subtotal, $assignments, $tasks, $jobTaskLabels, $taskNames);
            foreach ($payments[$id] ?? [] as $payment) {
                $invoice->payments()->create([
                    'paid_on' => $this->date($payment['Date']) ?? $invoiceDate, 'amount_cents' => $this->cents($this->decimal($payment['Amount']) ?? '0'),
                    'reference' => $this->optional($payment['Reference'] ?? ''),
                ]);
                $this->count('payments', 'created');
            }

            $this->link('invoice', $id, $invoice);
            $this->count('invoices', 'created');
            $map[$id] = $invoice->id;
        }

        return $map;
    }

    /** @param list<array{0: string, 1: array}> $lines */
    private function createLines(Invoice $invoice, array $row, array $lines, BigDecimal $subtotal, array $assignments, array $tasks, $jobTaskLabels, $taskNames): void
    {
        $lineTotal = BigDecimal::zero();
        foreach ($lines as [$kind, $line]) {
            $amount = $this->decimal($line['Final Amount']) ?? '0';
            $lineTotal = $lineTotal->plus($amount);
            $rate = (int) round((float) ($this->decimal($line['Tax Rate1']) ?? '0'));
            if (! in_array($rate, [0, 10], true)) {
                throw new InvalidArgumentException("Invoice {$row['Invoice Number']} has a {$rate}% tax line. WorkflowCraft supports 0% and 10% GST.");
            }
            $minutes = $kind === 'task' ? $this->decimal($line['Time'] ?? '') : null;
            $unit = $this->decimal($kind === 'task' ? ($line['Billable Rate'] ?? '') : ($line['Unit Price'] ?? ''));
            $invoice->items()->create([
                'kind' => $kind, 'job_task_id' => $kind === 'task' ? ($assignments[$line['Job Task Id']] ?? null) : null,
                'minutes' => $minutes !== null ? (int) round((float) $minutes) : null,
                'quantity' => $kind === 'cost' ? $this->decimal($line['Quantity'] ?? '') : null,
                'unit_cents' => $unit !== null ? $this->cents($unit) : null,
                'note' => $this->optional($kind === 'task' ? ($line['Invoice Task Description'] ?? '') : ($line['Invoice Cost Notes'] ?? ''), 20000),
                'description' => mb_substr($kind === 'task'
                    ? $this->taskLine($line, $assignments, $tasks, $jobTaskLabels, $taskNames)
                    : implode(' · ', array_filter([$line['Invoice Cost Description'], $line['Invoice Cost Notes'] ?? '', $this->quantity($line)])), 0, 20000),
                'amount_cents' => $this->cents($amount), 'gst_rate' => $rate,
            ]);
        }
        if (! $lineTotal->isEqualTo($subtotal)) {
            $this->warnings[] = "Invoice {$row['Invoice Number']}: its lines add up to {$lineTotal} but WorkflowMax approved {$subtotal}. Check it after importing.";
        }
    }

    /**
     * Bring an invoice an earlier import brought in up to date with WorkflowMax: its number, dates, status and payments,
     * and, while it is still a draft here, its lines.
     *
     * @return bool whether anything changed
     */
    private function syncInvoice(Invoice $invoice, array $row, array $lines, array $payments, array $assignments, array $tasks, $jobTaskLabels, $taskNames): bool
    {
        $draft = strcasecmp($row['Invoice Number'], 'Draft') === 0;
        $paid = BigDecimal::zero();
        $lastPayment = null;
        foreach ($payments as $payment) {
            $paid = $paid->plus($this->decimal($payment['Amount']) ?? '0');
            $lastPayment = max($lastPayment, $this->date($payment['Date']));
        }
        $subtotal = BigDecimal::of($this->decimal($row['Approved Amount']) ?? '0');
        $tax = BigDecimal::of($this->decimal($row['Approved Amount Tax']) ?? '0');
        $total = $subtotal->plus($tax);
        $status = match (true) {
            $this->flag($row['Is Cancelled']) => 'void',
            $draft => 'draft',
            $total->isPositive() && $paid->isGreaterThanOrEqualTo($total) => 'paid',
            default => 'approved',
        };
        $invoiceDate = $this->date($row['Invoice Date']) ?? $invoice->invoice_date->toDateString();
        $approved = in_array($status, ['approved', 'paid'], true);
        $wasDraft = $invoice->status === 'draft';

        $invoice->fill([
            'reference' => $draft ? $invoice->reference : $this->text($row['Invoice Number'], 50), 'status' => $status,
            'invoice_date' => $invoiceDate, 'due_date' => $this->date($row['Invoice Due Date']) ?? $invoiceDate,
            'gst_cents' => $draft ? $invoice->gst_cents : $this->cents((string) $tax),
            'approved_by' => $approved ? ($invoice->approved_by ?? $this->importer) : null,
            'approved_at' => $approved ? ($invoice->approved_at ?? $invoiceDate) : null,
            'paid_at' => $status === 'paid' ? $lastPayment : null, 'voided_at' => $status === 'void' ? ($invoice->voided_at ?? now()->toDateString()) : null,
        ]);
        if (($description = $this->optional($row['Invoice Description'] ?? '', 20000)) !== null) {
            $invoice->description = $description;
        }
        $changed = $invoice->isDirty();
        if ($changed) {
            $invoice->save();
        }

        // A draft's lines can still change in WorkflowMax; once it's approved there they're fixed.
        if ($wasDraft) {
            $before = $invoice->items()->orderBy('id')->get(['kind', 'job_task_id', 'minutes', 'amount_cents', 'gst_rate', 'description'])->toArray();
            $invoice->items()->delete();
            $this->createLines($invoice, $row, $lines, $subtotal, $assignments, $tasks, $jobTaskLabels, $taskNames);
            $after = $invoice->items()->orderBy('id')->get(['kind', 'job_task_id', 'minutes', 'amount_cents', 'gst_rate', 'description'])->toArray();
            $changed = $changed || $before != $after;
        }

        // Payments follow WorkflowMax: new ones are added and ones removed there are removed here.
        $wanted = [];
        foreach ($payments as $payment) {
            $wanted[] = ['paid_on' => $this->date($payment['Date']) ?? $invoiceDate, 'amount_cents' => $this->cents($this->decimal($payment['Amount']) ?? '0'),
                'reference' => $this->optional($payment['Reference'] ?? '')];
        }
        foreach ($invoice->payments()->get() as $existing) {
            $index = collect($wanted)->search(fn ($payment) => $payment['paid_on'] === $existing->paid_on->toDateString() && $payment['amount_cents'] === $existing->amount_cents);
            if ($index === false) {
                $existing->delete();
                $this->count('payments', 'removed');
                $changed = true;
            } else {
                unset($wanted[$index]);
            }
        }
        foreach ($wanted as $payment) {
            $invoice->payments()->create($payment);
            $this->count('payments', 'created');
            $changed = true;
        }

        return $changed;
    }

    private function importCosts(array $rows, array $invoiceCosts, array $jobs, array $invoices): void
    {
        // Job costs that were billed are linked to the invoice line that billed them, so they are never billed twice.
        $billed = [];
        foreach ($invoiceCosts as $line) {
            if (isset($invoices[$line['Invoice ID']])) {
                $billed[] = ['job' => $line['Job ID'] ?? '', 'cost' => $line['Job Cost Id'] ?? '', 'description' => $line['Invoice Cost Description'], 'amount' => $this->decimal($line['Final Amount']), 'invoice' => $invoices[$line['Invoice ID']]];
            }
        }
        foreach ($rows as $row) {
            if (! isset($jobs[$row['Job Id']])) {
                $this->count('expenses', 'skipped');
                continue;
            }
            $hash = hash('sha256', implode("\n", [$row['Job Id'], $row['Date'], $row['Description'], $row['Quantity'], $row['Unit Cost'], $row['Unit Price']]));
            $source = ($row['Id'] ?? '') !== '' ? $row['Id'] : $hash;
            if (isset($this->refs['job_cost'][$source]) || isset($this->refs['job_cost'][$hash])) {
                // A cost invoiced in WorkflowMax since the last import is linked to that invoice so it isn't billed again.
                $linked = false;
                foreach ($this->sync && ($row['Id'] ?? '') !== '' ? $billed : [] as $line) {
                    if ($line['cost'] === $row['Id']) {
                        $expense = JobExpense::whereKey($this->refs['job_cost'][$source] ?? $this->refs['job_cost'][$hash])->whereNull('invoice_id')->first();
                        if ($expense) {
                            // Billed in WorkflowMax, so it no longer waits for a manager's review here.
                            if ($expense->status === 'submitted') {
                                $expense->update(['status' => 'approved', 'reviewed_by' => $this->importer, 'reviewed_at' => now()]);
                            }
                            JobExpense::whereKey($expense->id)->update(['invoice_id' => $line['invoice']]);
                            $linked = true;
                        }
                        break;
                    }
                }
                $this->count('expenses', $linked ? 'updated' : 'matched');
                continue;
            }
            $quantity = BigDecimal::of($this->decimal($row['Quantity']) ?? '1');
            $cost = (string) $quantity->multipliedBy($this->decimal($row['Unit Cost']) ?? '0')->toScale(2, RoundingMode::HalfUp);
            $price = (string) $quantity->multipliedBy($this->decimal($row['Unit Price']) ?? '0')->toScale(2, RoundingMode::HalfUp);
            $date = $this->date($row['Date']) ?? throw new InvalidArgumentException('A job cost has no date.');
            // The same cost from an export and from the API is stored under different keys, so match it by what it is.
            $existing = JobExpense::where('work_job_id', $jobs[$row['Job Id']])->whereDate('expense_date', $date)->where('description', trim($row['Description']))
                ->where('billable_amount', $price)->whereNotIn('id', $this->created['job_cost'] ?? [])->first();
            if ($existing) {
                $this->link('job_cost', $source, $existing);
                $this->count('expenses', 'matched');
                continue;
            }
            $invoice = null;
            foreach ($billed as $index => $line) {
                if (($row['Id'] ?? '') !== '' && $line['cost'] === $row['Id']) {
                    $invoice = $line['invoice'];
                    unset($billed[$index]);
                    break;
                }
            }
            foreach ($invoice ? [] : $billed as $index => $line) {
                if ($line['description'] === $row['Description'] && ($line['job'] === '' || $line['job'] === $row['Job Id'])
                    && $line['amount'] !== null && BigDecimal::of($line['amount'])->isEqualTo($price)) {
                    $invoice = $line['invoice'];
                    unset($billed[$index]);
                    break;
                }
            }
            $billable = $this->flag($row['Billable']);
            // A billable cost no invoice billed waits for a manager's review rather than going straight into billing.
            $review = $billable && ! $invoice;
            $expense = JobExpense::create([
                'work_job_id' => $jobs[$row['Job Id']], 'user_id' => WorkJob::whereKey($jobs[$row['Job Id']])->value('manager_id') ?? $this->importer,
                'expense_date' => $date,
                'description' => $this->text($row['Description']), 'supplier' => null, 'cost_amount' => $cost, 'billable_amount' => $price,
                'is_billable' => $billable, 'status' => $review ? 'submitted' : 'approved',
                'reviewed_by' => $review ? null : $this->importer, 'reviewed_at' => $review ? null : now(),
                'review_note' => 'Imported from WorkflowMax'.(($row['Notes'] ?? '') !== '' ? ': '.mb_substr($row['Notes'], 0, 1900) : '.'),
            ]);
            if ($invoice) {
                JobExpense::whereKey($expense->id)->update(['invoice_id' => $invoice]);
            } elseif ($review) {
                $this->warnings[] = "Job cost “{$row['Description']}” ({$price}) is billable but no invoice in the export billed it. It is waiting for review on its job’s expenses page, so it is not billed until a manager approves it.";
            }
            $this->link('job_cost', $source, $expense);
            $this->created['job_cost'][] = $expense->id;
            $this->count('expenses', 'created');
        }
    }

    private function importTime(array $rows, array $jobTasks, array $assignments): void
    {
        $known = \App\Services\Timesheets\ImportedTimeCutover::knownSources();
        $batch = [];
        foreach ($rows as $id => $row) {
            $id = (string) $id;
            if ($known->has($id)) {
                $this->count('time', 'matched');
                continue;
            }
            $user = $this->staff[$row['Staff']]['id'] ?? null;
            // WorkflowMax puts the job task's ID in "Task Name" and the job's ID in "Job No"; both must agree.
            $assignment = $assignments[$row['Task Name']] ?? null;
            $sameJob = ! isset($row['Job No']) || ($jobTasks[$row['Task Name']]['Job Id'] ?? null) === $row['Job No'];
            if (! $user || ! $assignment || ! $sameJob) {
                $this->count('time', 'skipped');
                continue;
            }
            $minutes = $this->value($row['Time (Duration)']);
            $date = $this->date($row['Date (DD/MM/YYYY)']);
            if (! $date || ! preg_match('/^\d{1,4}$/D', $minutes) || (int) $minutes > 1440 || strlen($id) > 100 || ! mb_check_encoding($row['Note'], 'UTF-8')) {
                throw new InvalidArgumentException('The export contains an invalid time entry date, duration, identifier or note.');
            }
            $batch[] = [
                'organisation_id' => Organisation::currentId(), 'source_id' => $id, 'user_id' => $user, 'job_task_id' => $assignment,
                'entry_date' => $date, 'minutes' => (int) $minutes, 'is_billable' => $this->flag($row['Billable']),
                'notes' => $row['Note'] === '' ? null : mb_substr($row['Note'], 0, 20000), 'created_at' => now(),
            ];
            $this->count('time', 'created');
        }
        foreach (array_chunk($batch, 200) as $chunk) {
            HistoricalTimeEntry::insert($chunk);
        }
    }

    /**
     * Time from the WorkflowMax API becomes ordinary timesheet entries. WorkflowMax says which invoice billed each entry,
     * so billed time is linked to that invoice and is never billed again, and unbilled time is ready to invoice here.
     * Timesheets for periods that ended before the switch-over date (or before today, without one) are approved, since
     * WorkflowMax already reviewed that time; later time goes onto timesheets people can edit and submit. Time from an
     * earlier import is moved, not copied. Time on locked dates stays as read-only history.
     */
    private function importApiTime(array $rows, array $assignments, array $invoices): void
    {
        $organisationId = Organisation::currentId();
        $openFrom = Organisation::option('time_cutover') ?: CarbonImmutable::now(Organisation::timezone())->toDateString();
        $lockedTo = Organisation::option('wip_lock_date');
        $payroll = PayrollPeriod::whereNotNull('locked_at')->get(['start_date', 'end_date']);
        $rates = OrganisationMembership::where('organisation_id', $organisationId)->pluck('base_pay_rate', 'user_id');
        $voided = Invoice::whereIn('id', $invoices)->where('status', 'void')->pluck('id')->flip();
        $jobTasks = JobTask::whereIn('id', $assignments)->with('task', 'job')->get()->keyBy('id');

        // Entries an earlier import put on timesheets or kept as history, by WorkflowMax ID and, in case an export
        // used other IDs, by person, job task, date and length.
        $placed = TimesheetEntry::whereNotNull('import_source')->whereHas('week')->with('week:id,user_id,status')->get(['id', 'timesheet_week_id', 'job_task_id', 'entry_date', 'hours', 'notes', 'is_billable', 'invoice_id', 'payroll_period_id', 'import_source']);
        $fromWorkflowMax = array_flip(array_map('intval', $invoices));
        $seen = [];
        $placedById = $placed->keyBy('import_source');
        $placedByShape = $placed->groupBy(fn ($entry) => $this->timeShape($entry->week->user_id, $entry->job_task_id, $entry->entry_date->toDateString(), (int) round((float) $entry->hours * 60)))->map->all()->all();
        $history = HistoricalTimeEntry::get(['id', 'source_id', 'user_id', 'job_task_id', 'entry_date', 'minutes']);
        $historyById = $history->keyBy('source_id');
        $historyByShape = $history->groupBy(fn ($entry) => $this->timeShape($entry->user_id, $entry->job_task_id, $entry->entry_date->toDateString(), $entry->minutes))->map->all()->all();
        $usedHistory = [];

        $sheets = [];
        $keep = [];
        $unbilledClosed = 0;
        $unknownInvoice = 0;
        foreach ($rows as $id => $row) {
            $id = (string) $id;
            $user = $this->staff[$row['Staff']]['id'] ?? null;
            $assignment = $assignments[$row['Job Task Id']] ?? null;
            if (! $user || ! $assignment) {
                $this->count('time', 'skipped');
                continue;
            }
            $minutes = $this->value($row['Minutes']);
            $date = $this->date($row['Date']);
            if (! $date || ! preg_match('/^\d{1,4}$/D', $minutes) || (int) $minutes > 1440 || strlen($id) > 100 || ! mb_check_encoding($row['Note'], 'UTF-8')) {
                throw new InvalidArgumentException('WorkflowMax sent a time entry with an invalid date, duration, identifier or note.');
            }
            $minutes = (int) $minutes;
            $shape = $this->timeShape($user, $assignment, $date, $minutes);

            // An invoice cancelled in WorkflowMax gave its time back to be billed again.
            $invoice = null;
            if ($row['Invoice Id'] !== '') {
                $invoice = $invoices[$row['Invoice Id']] ?? false;
                $invoice = $invoice !== false && $voided->has($invoice) ? null : $invoice;
            }

            // A match by shape never takes an entry that a later row will claim by its own ID.
            $entry = $placedById->get($id);
            while (! $entry && ! empty($placedByShape[$shape])) {
                $candidate = array_shift($placedByShape[$shape]);
                $entry = isset($rows[$candidate->import_source]) ? null : $candidate;
            }
            if ($entry && $this->sync && ! $this->frozen($entry, $fromWorkflowMax, $openFrom, $lockedTo)) {
                // Changed in WorkflowMax since the last import. A move to another day or person goes onto that timesheet instead.
                if ($entry->entry_date->toDateString() !== $date || $entry->week->user_id !== $user) {
                    $entry->delete();
                    $entry = null;
                    $this->count('time', 'removed');
                } else {
                    $billed = $invoice !== false ? $invoice : $entry->invoice_id;
                    $entry->fill([
                        'job_task_id' => $assignment, 'hours' => number_format(round($minutes / 60, 2), 2, '.', ''), 'is_billable' => $this->flag($row['Billable']),
                        'notes' => $row['Note'] === '' ? null : mb_substr($row['Note'], 0, 2000),
                    ]);
                    $changed = $entry->isDirty() || $billed !== $entry->invoice_id;
                    if ($entry->isDirty()) {
                        $entry->save();
                    }
                    if ($billed !== $entry->invoice_id) {
                        TimesheetEntry::whereKey($entry->id)->update(['invoice_id' => $billed]);
                        if ($billed) {
                            $this->count('time_invoiced', 'created');
                        }
                    }
                    $seen[$entry->id] = true;
                    $this->count('time', $changed ? 'updated' : 'matched');
                    continue;
                }
            }
            if ($entry) {
                $seen[$entry->id] = true;
                if ($invoice && $entry->invoice_id === null) {
                    TimesheetEntry::whereKey($entry->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice]);
                    $this->count('time_invoiced', 'created');
                }
                $this->count('time', 'matched');
                continue;
            }

            $old = $historyById->get($id);
            if ($old && isset($usedHistory[$old->id])) {
                $old = null;
            }
            while (! $old && ! empty($historyByShape[$shape])) {
                $candidate = array_shift($historyByShape[$shape]);
                $old = isset($usedHistory[$candidate->id]) || isset($rows[$candidate->source_id]) ? null : $candidate;
            }
            if ($old) {
                $usedHistory[$old->id] = true;
            }

            // Billed on an invoice that wasn't downloaded: kept as history so it can't be billed a second time.
            if ($invoice === false) {
                $unknownInvoice++;
            }
            $inLockedPayroll = $payroll->contains(fn ($period) => substr((string) $period->start_date, 0, 10) <= $date && substr((string) $period->end_date, 0, 10) >= $date);
            $sheet = null;
            if ($invoice !== false && ! ($lockedTo && $date <= $lockedTo) && ! $inLockedPayroll) {
                $sheets[$user] ??= TimesheetWeek::where('user_id', $user)->get();
                $period = TimesheetPeriod::among($sheets[$user], $date);
                $sheet = $period->sheet;
                if (! $sheet) {
                    $approved = $period->end()->toDateString() < $openFrom;
                    $sheet = TimesheetWeek::create([
                        'user_id' => $user, 'week_start' => $period->start->toDateString(), 'days' => $period->days, 'organisation_id' => $organisationId,
                        'status' => $approved ? 'approved' : 'draft', 'submitted_at' => $approved ? now() : null,
                        'reviewed_by' => $approved ? $this->importer : null, 'reviewed_at' => $approved ? now() : null,
                        'review_note' => $approved ? 'Imported from WorkflowMax.' : null,
                    ]);
                    $sheets[$user]->push($sheet);
                    $this->count('timesheets', 'created');
                } elseif ($date >= $openFrom && ! $sheet->isEditable()) {
                    // Like the switch-over, never change a submitted or approved timesheet's current work.
                    $sheet = null;
                }
            }

            if (! $sheet) {
                if (! $old) {
                    $keep[] = [
                        'organisation_id' => $organisationId, 'source_id' => $id, 'user_id' => $user, 'job_task_id' => $assignment,
                        'entry_date' => $date, 'minutes' => $minutes, 'is_billable' => $this->flag($row['Billable']),
                        'notes' => $row['Note'] === '' ? null : mb_substr($row['Note'], 0, 20000), 'created_at' => now(),
                    ];
                }
                $this->count('time', 'history');
                continue;
            }

            $billable = $this->flag($row['Billable']);
            $created = $sheet->entries()->create([
                'job_task_id' => $assignment, 'entry_date' => $date, 'hours' => number_format(round($minutes / 60, 2), 2, '.', ''),
                'notes' => $row['Note'] === '' ? null : mb_substr($row['Note'], 0, 2000), 'is_billable' => $billable,
                'pay_rate' => $this->decimal($row['Base Rate']) ?? $rates[$user] ?? '0.00',
                'billable_rate' => $this->decimal($row['Charge Rate']) ?? $jobTasks[$assignment]->effectiveBillableRate(),
                'multiplier' => '1.00', 'multiply_billable' => false, 'is_ordinary' => true, 'import_source' => $id,
            ]);
            if ($invoice) {
                $created->forceFill(['invoice_id' => $invoice])->save();
                $this->count('time_invoiced', 'created');
            } elseif ($billable && $date < $openFrom && in_array($jobTasks[$assignment]->job?->state, ['completed', 'cancelled'], true)) {
                $unbilledClosed += $minutes;
            }
            if ($old) {
                $old->delete();
                $this->count('time', 'moved');
            } else {
                $this->count('time', 'created');
            }
        }
        foreach (array_chunk($keep, 200) as $chunk) {
            HistoricalTimeEntry::insert($chunk);
        }

        // Time deleted in WorkflowMax since the last import. Only entries the API brought in are considered (an export's
        // rows have numeric IDs), and never ones that have been paid, locked or billed here.
        foreach ($this->sync ? $placed : [] as $entry) {
            if (! isset($seen[$entry->id]) && ! isset($rows[$entry->import_source]) && Str::isUuid($entry->import_source)
                && ! $this->frozen($entry, $fromWorkflowMax, $openFrom, $lockedTo)) {
                TimesheetEntry::whereKey($entry->id)->delete();
                $this->count('time', 'removed');
            }
        }

        if ($unbilledClosed) {
            $this->warnings[] = number_format($unbilledClosed / 60, 1).' hours of billable time on completed or cancelled jobs was never invoiced in WorkflowMax. It shows as unbilled work on those jobs.';
        }
        if ($unknownInvoice) {
            $this->warnings[] = number_format($unknownInvoice).' time '.($unknownInvoice === 1 ? 'entry was' : 'entries were').' billed on invoices that weren’t downloaded, so '.($unknownInvoice === 1 ? 'it stays' : 'they stay').' as read-only history and can’t be billed again.';
        }
    }

    /** Whether a timesheet entry must stay as it is: paid, in a locked period, billed by an invoice made here, or on a timesheet already submitted. */
    private function frozen(TimesheetEntry $entry, array $fromWorkflowMax, string $openFrom, ?string $lockedTo): bool
    {
        $date = $entry->entry_date->toDateString();

        return $entry->payroll_period_id !== null || ($lockedTo && $date <= $lockedTo)
            || ($entry->invoice_id !== null && ! isset($fromWorkflowMax[$entry->invoice_id]))
            || ($date >= $openFrom && ! $entry->week->isEditable());
    }

    private function timeShape(int $user, int $assignment, string $date, int $minutes): string
    {
        return $user.'|'.$assignment.'|'.$date.'|'.$minutes;
    }

    private function taskLine(array $line, array $assignments, array $tasks, $jobTasks, $taskNames): string
    {
        $assignment = $jobTasks[$assignments[$line['Job Task Id']] ?? 0] ?? null;
        $name = $assignment?->task?->name ?? $taskNames[$tasks[$line['Task Id']] ?? 0] ?? 'Task';
        $label = $line['Label'] ?? '' ?: $assignment?->label;
        $minutes = $this->decimal($line['Time'] ?? '');
        $hours = $minutes !== null && (float) $minutes > 0 ? rtrim(rtrim(number_format((float) $minutes / 60, 2, '.', ''), '0'), '.').' h' : null;
        $rate = $this->decimal($line['Billable Rate'] ?? '');

        return implode(' · ', array_filter([$name, $label, $line['Invoice Task Description'] ?? '', $hours, $hours && $rate !== null ? '$'.$rate.'/h' : null]));
    }

    private function quantity(array $line): ?string
    {
        $quantity = $this->decimal($line['Quantity'] ?? '');
        $price = $this->decimal($line['Unit Price'] ?? '');

        return $quantity !== null && $price !== null && (float) $quantity !== 1.0 ? $quantity.' × $'.$price : null;
    }

    /**
     * Save a model, filling only attributes that are empty on an existing record. On a resync, a record already linked to
     * this WorkflowMax ID takes every value WorkflowMax sent instead; a value WorkflowMax left empty never clears one here.
     *
     * @param  class-string<Model>  $class
     */
    private function save(string $counter, string $type, string $sourceId, ?Model $model, string $class, array $attributes): Model
    {
        if ($model === null) {
            $model = new $class(array_filter($attributes, fn ($value) => $value !== null));
            $model->save();
            $this->count($counter, 'created');
        } else {
            $overwrite = $this->sync && ($this->refs[$type][$sourceId] ?? null) === $model->getKey();
            foreach ($attributes as $key => $value) {
                $current = $model->getAttribute($key);
                if ($value === null) {
                    continue;
                }
                if (is_array($value)) {
                    $merged = $overwrite ? array_replace($current ?? [], $value) : ($current ?? []) + $value;
                    if ($merged != ($current ?? [])) {
                        $model->setAttribute($key, $merged);
                    }
                } elseif ($current === null || $current === '') {
                    $model->setAttribute($key, $value);
                } elseif ($overwrite && ! (is_numeric($current) && is_numeric($value) && (float) $current === (float) $value)) {
                    $model->setAttribute($key, $value);
                }
            }
            $changed = $model->isDirty();
            if ($changed) {
                $model->save();
            }
            $this->count($counter, $changed ? 'updated' : 'matched');
        }
        $this->link($type, $sourceId, $model);

        return $model;
    }

    private function find(string $type, string $sourceId, ?callable $fallback = null): ?Model
    {
        $class = [
            'client' => Client::class, 'client_address' => ClientAddress::class, 'contact' => ClientContact::class, 'task' => Task::class,
            'job' => WorkJob::class, 'job_task' => JobTask::class, 'custom_field' => CustomField::class, 'invoice' => Invoice::class,
        ][$type];
        if (isset($this->refs[$type][$sourceId])) {
            $model = $type === 'job_task'
                ? JobTask::whereKey($this->refs[$type][$sourceId])->whereHas('job')->first()
                : $class::find($this->refs[$type][$sourceId]);
            if ($model) {
                return $model;
            }
        }

        return $fallback ? $fallback() : null;
    }

    private function link(string $type, string $sourceId, Model $model): void
    {
        if (($this->refs[$type][$sourceId] ?? null) === $model->getKey()) {
            return;
        }
        ExternalReference::updateOrCreate(
            ['source' => self::SOURCE, 'source_type' => $type, 'source_id' => $sourceId],
            ['model_type' => $model->getMorphClass(), 'model_id' => $model->getKey()],
        );
        $this->refs[$type][$sourceId] = $model->getKey();
    }

    private function count(string $type, string $outcome): void
    {
        $this->counts[$type][$outcome] = ($this->counts[$type][$outcome] ?? 0) + 1;
    }

    private function details(array $row, array $columns): array
    {
        $details = [];
        foreach ($columns as $column) {
            if (($row[$column] ?? '') !== '') {
                $details[$column] = mb_substr($this->value($row[$column]), 0, 2000);
            }
        }

        return $details;
    }

    private function readTable(string $table, array $columns, $stream, bool $keyed): array
    {
        $header = fgetcsv($stream, escape: '');
        if (! $header) {
            throw new InvalidArgumentException("Missing headers in {$table}.csv.");
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        if (array_diff($columns, $header) || count($header) !== count(array_unique($header))) {
            throw new InvalidArgumentException("Unexpected headers in {$table}.csv.");
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $line++;
            if ($values === [null]) {
                continue;
            }
            if (count($values) !== count($header) || $line > 200001) {
                throw new InvalidArgumentException("Invalid or oversized {$table}.csv at record {$line}.");
            }

            $row = array_map(fn ($value) => $this->value(trim($value ?? '')), array_combine($header, $values));
            if (! mb_check_encoding(implode('', $row), 'UTF-8')) {
                throw new InvalidArgumentException("{$table}.csv is not UTF-8 text.");
            }
            if (! $keyed) {
                $rows[] = $row;
                continue;
            }
            $id = $this->text($row['Id'], 100);
            if (isset($rows[$id])) {
                throw new InvalidArgumentException("Duplicate IDs in {$table}.csv.");
            }
            $rows[$id] = $row;
        }

        return $rows;
    }

    /**
     * WorkflowMax protects spreadsheet cells: numbers arrive as ="12.5" and values such as phone numbers
     * starting with + arrive as '+61…. Remove those wrappers only.
     */
    private function value(string $value): string
    {
        if (preg_match('/^="([^"]*)"$/D', $value, $parts)) {
            return $parts[1];
        }

        return preg_match('/^\'[+=\-@]/', $value) ? substr($value, 1) : $value;
    }

    private function decimal(string $value): ?string
    {
        $value = $this->value($value);
        if ($value === '') {
            return null;
        }
        if (! preg_match('/^-?\d{1,10}(?:\.\d{1,6})?$/D', $value)) {
            throw new InvalidArgumentException('The export contains an invalid amount, rate or time.');
        }

        return (string) BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }

    private function cents(string $amount): int
    {
        return BigDecimal::of($amount)->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    private function flag(string $value, bool $strict = true): bool
    {
        return match (strtolower($this->value($value))) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no', '' => false,
            default => $strict ? throw new InvalidArgumentException('The export contains an invalid yes/no value.') : false,
        };
    }

    private function date(string $value): ?string
    {
        return $this->dateTime($value)?->toDateString();
    }

    private function dateTime(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach (['!Y-m-d H:i:s', '!Y-m-d\TH:i:s', '!Y-m-d', '!d/m/Y H:i:s', '!d/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, substr($value, 0, 19));
            } catch (Throwable) {
                continue;
            }
            if ($date !== false) {
                return $date;
            }
        }
        throw new InvalidArgumentException("The export contains an invalid date ({$value}).");
    }

    private function digits(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value);

        return $digits === '' ? null : substr($digits, 0, 20);
    }

    private function optional(string $value, int $limit = 255): ?string
    {
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }

    private function text(string $value, int $limit = 255): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $limit || str_contains($value, "\0")) {
            throw new InvalidArgumentException('The export contains a blank, invalid or oversized identifier or name.');
        }

        return $value;
    }
}
