<?php

namespace App\Services\WorkflowMaxApi;

use App\Models\WorkflowMaxConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads everything the import needs from the WorkflowMax API. WorkflowMax allows 60 requests a minute and shared
 * hosting cuts web requests off after a short time, so the download runs as a series of short steps: each one fetches
 * pages for a few seconds, saves its progress to a private file, and the browser asks for the next step until it's done.
 */
class WorkflowMaxDownload
{
    /** How long one step keeps fetching before handing back to the browser. */
    public const BUDGET = 20;

    /** A finished download is reused for previews and the import for this long. */
    private const FRESH_HOURS = 12;

    private const JOB_STATUSES = ['standard', 'on-hold', 'completed', 'cancelled'];

    public function __construct(private WorkflowMaxConnection $connection, private ?WorkflowMaxClient $client = null)
    {
        $this->client ??= new WorkflowMaxClient($connection);
    }

    public function path(): string
    {
        return 'workflowmax-api/organisation-'.$this->connection->organisation_id.'.json.gz';
    }

    public function state(): ?array
    {
        $raw = Storage::disk('local')->get($this->path());
        $json = $raw === null ? null : json_decode((string) @gzdecode($raw), true);

        return is_array($json) && ($json['account_id'] ?? null) === $this->connection->account_id ? $json : null;
    }

    /** The finished download, if there is a recent one for the connected WorkflowMax organisation. */
    public function finished(): ?array
    {
        $state = $this->state();
        if (! $state || empty($state['finished_at']) || $state['finished_at'] < now()->subHours(self::FRESH_HOURS)->timestamp) {
            return null;
        }

        return $state;
    }

    /** Identifies the downloaded data, so an import runs on exactly what was previewed. */
    public function fingerprint(): ?string
    {
        $raw = Storage::disk('local')->get($this->path());

        return $raw === null ? null : hash('sha256', $raw);
    }

    public function forget(): void
    {
        Storage::disk('local')->delete($this->path());
    }

    /**
     * @param  bool  $fresh  start again if the saved download has finished, but carry on one that stopped part way
     * @return array{done: bool, message: string, wait: int}
     */
    public function step(bool $restart = false, float $budget = self::BUDGET, bool $fresh = false): array
    {
        $lock = Cache::lock('workflowmax-download:'.$this->connection->organisation_id, (int) $budget + 120);
        if (! $lock->get()) {
            return ['done' => false, 'message' => 'Another download step is running…', 'wait' => 3];
        }

        try {
            $state = $restart ? null : $this->state();
            if ($state && ! empty($state['finished_at']) && $this->finished() && ! $fresh) {
                return ['done' => true, 'message' => $this->summary($state), 'wait' => 0];
            }
            if (! $state || ! empty($state['finished_at'])) {
                $state = $this->fresh();
            }

            $deadline = microtime(true) + $budget;
            try {
                while ($state['queue'] && microtime(true) < $deadline) {
                    $wait = $this->client->waitSeconds();
                    if ($wait && microtime(true) + $wait > $deadline) {
                        return ['done' => false, 'message' => $this->progress($state).' Waiting for WorkflowMax’s rate limit…', 'wait' => $wait];
                    }
                    $this->fetch($state);
                }
            } finally {
                if (! $state['queue']) {
                    $state['finished_at'] = now()->timestamp;
                }
                $this->save($state);
            }

            return $state['queue']
                ? ['done' => false, 'message' => $this->progress($state), 'wait' => 0]
                : ['done' => true, 'message' => $this->summary($state), 'wait' => 0];
        } finally {
            $lock->release();
        }
    }

    private function fresh(): array
    {
        $queue = [
            $this->item('staff', 'staff', ['includes' => 'contact-details']),
            $this->item('tasks', 'tasks'),
            $this->item('categories', 'job-categories'),
            $this->item('clients', 'clients', ['includes' => 'addresses,contacts,contact-details,billing-details']),
        ];
        foreach (self::JOB_STATUSES as $status) {
            $queue[] = $this->item('jobs', 'jobs', ['status' => $status, 'includes' => 'tasks,staff,notes,phases,costs'], 'pagesize', 200, ['status' => $status]);
        }
        $queue[] = $this->item('invoices', 'invoices', ['includes' => 'jobs,details,payments'], 'pagesize', 200);
        $queue[] = $this->item('timesheets', 'timesheets', ['includes' => 'wip', 'dateFrom' => '2000-01-01', 'dateTo' => now()->addYears(2)->toDateString()]);

        return [
            'account_id' => $this->connection->account_id, 'started_at' => now()->timestamp, 'finished_at' => null, 'requests' => 0,
            'queue' => $queue, 'wip' => null, 'warnings' => [],
            'data' => ['staff' => [], 'tasks' => [], 'categories' => [], 'clients' => [], 'jobs' => [], 'invoices' => [], 'timesheets' => [], 'invoice_time' => []],
        ];
    }

    private function item(string $target, string $path, array $query = [], string $size = 'pageSize', int $per = 1000, array $extra = []): array
    {
        return ['target' => $target, 'path' => $path, 'query' => $query, 'size' => $size, 'per' => $per, 'page' => 1, 'seen' => 0] + $extra;
    }

    /** Fetch the next page of the first item in the queue. */
    private function fetch(array &$state): void
    {
        $item = &$state['queue'][0];
        try {
            $json = $this->client->get($item['path'], $item['query'] + ['page' => $item['page'], $item['size'] => $item['per']]);
        } catch (WorkflowMaxApiException $exception) {
            $refused = in_array($exception->status, [400, 422], true);
            if ($refused && $item['target'] === 'timesheets' && isset($item['query']['includes'])) {
                // Invoice details on time entries are only offered to some apps; without them each invoice's time is looked up instead.
                unset($item['query']['includes']);
                $state['wip'] = false;

                return;
            }
            if ($refused && $item['target'] === 'jobs') {
                $state['warnings'][] = "WorkflowMax didn’t accept the “{$item['status']}” job status filter, so those jobs weren’t downloaded.";
                array_shift($state['queue']);

                return;
            }
            throw $exception;
        }
        $state['requests']++;

        $rows = $json['data'] ?? [];
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new WorkflowMaxApiException("WorkflowMax sent an unexpected list for {$item['path']}.");
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            match ($item['target']) {
                'jobs' => $state['data']['jobs'][] = $row + ['_status' => $item['status']],
                'timesheets' => $state['data']['timesheets'][] = $this->timesheet($row),
                'invoice_time' => $state['data']['invoice_time'][$item['invoice']][] = (string) ($row['uuid'] ?? ''),
                default => $state['data'][$item['target']][] = $row,
            };
        }
        if ($item['target'] === 'timesheets' && $state['wip'] === null) {
            $state['wip'] = $rows === [] || collect($rows)->contains(fn ($row) => is_array($row) && array_key_exists('wip', $row));
        }

        $item['seen'] += count($rows);
        $total = (int) ($json['total'] ?? 0);
        $more = $rows !== [] && $item['page'] < 1000 && ($total ? $item['seen'] < $total : count($rows) >= $item['per']);
        if ($more) {
            $item['page']++;

            return;
        }

        $finished = array_shift($state['queue']);
        if ($finished['target'] === 'timesheets' && $state['wip'] === false) {
            foreach ($this->invoicesWithTime($state['data']['invoices']) as $invoice) {
                $state['queue'][] = $this->item('invoice_time', 'timesheets', ['invoice' => $invoice], extra: ['invoice' => $invoice]);
            }
        }
    }

    /** Only the fields the import reads are kept, which keeps the saved download small. */
    private function timesheet(array $row): array
    {
        $wip = is_array($row['wip'] ?? null) ? $row['wip'] : [];
        $invoice = is_array($wip['invoice'] ?? null) ? $wip['invoice'] : [];

        return [
            'uuid' => $row['uuid'] ?? null, 'job' => $row['job']['uuid'] ?? null, 'jobTask' => $row['jobTask']['uuid'] ?? null,
            'staff' => $row['staff']['uuid'] ?? null, 'firstName' => $row['staff']['firstName'] ?? null, 'lastName' => $row['staff']['lastName'] ?? null,
            'time' => $row['time'] ?? null, 'date' => $row['date'] ?? null, 'note' => $row['note'] ?? null, 'billable' => $row['billable'] ?? null,
            'baseRate' => $wip['baseRate'] ?? null, 'chargeRate' => $wip['chargeRate'] ?? null, 'invoice' => $invoice['invoiceUUID'] ?? null,
        ];
    }

    /** @return list<string> invoices that billed time, the only ones worth asking about */
    private function invoicesWithTime(array $invoices): array
    {
        $found = [];
        foreach ($invoices as $invoice) {
            if (strtolower((string) ($invoice['status'] ?? '')) === 'cancelled' || empty($invoice['uuid'])) {
                continue;
            }
            foreach ($invoice['jobs'] ?? [] as $job) {
                foreach ($job['tasks'] ?? [] as $task) {
                    if ((float) ($task['time'] ?? 0) > 0) {
                        $found[$invoice['uuid']] = true;
                    }
                }
            }
        }

        return array_keys($found);
    }

    private function progress(array $state): string
    {
        $item = $state['queue'][0] ?? null;
        $what = match ($item['target'] ?? '') {
            'staff' => 'staff', 'tasks' => 'tasks', 'categories' => 'job categories', 'clients' => 'clients and contacts',
            'jobs' => str_replace('-', ' ', $item['status']).' jobs', 'invoices' => 'invoices', 'timesheets' => 'time entries',
            'invoice_time' => 'which time each invoice billed', default => 'data',
        };
        $left = $item && $item['target'] === 'invoice_time' ? ' ('.number_format(count($state['queue'])).' invoices to go)' : '';

        return 'Downloading '.$what.$left.'… '.number_format($state['requests']).' requests so far.';
    }

    private function summary(array $state): string
    {
        $data = $state['data'];

        return 'Downloaded '.number_format(count($data['clients'])).' clients, '.number_format(count($data['jobs'])).' jobs, '
            .number_format(count($data['invoices'])).' invoices and '.number_format(count($data['timesheets'])).' time entries from WorkflowMax.';
    }

    private function save(array $state): void
    {
        Storage::disk('local')->put($this->path(), gzencode(json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 6));
    }
}
