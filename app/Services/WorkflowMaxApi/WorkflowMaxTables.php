<?php

namespace App\Services\WorkflowMaxApi;

use Brick\Math\BigDecimal;

/**
 * Lays downloaded WorkflowMax API data out as the tables of a WorkflowMax export, so one importer handles both, with the
 * same matching, staff choices and preview. Time entries come through as "api_time", which the importer places on
 * timesheets linked to the invoices that billed them instead of keeping them as history.
 */
class WorkflowMaxTables
{
    /** Job states, standing in for WorkflowMax's own status list, which jobs were downloaded by. */
    private const STATUSES = ['standard' => 'Active', 'on-hold' => 'On hold', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    private const TABLES = [
        'staff', 'clients', 'client_addresses', 'contacts', 'client_contact', 'custom_fields', 'client_custom_field_values',
        'job_custom_field_values', 'job_statuses', 'job_categories', 'job_phases', 'jobs', 'tasks', 'job_tasks', 'job_staff',
        'job_task_staff', 'job_notes', 'job_costs', 'invoices', 'invoice_job', 'invoice_task', 'invoice_costs', 'payments',
        'job_timesheets', 'api_time',
    ];

    private array $tables = [];

    /** @return array<string, array> */
    public function from(array $data): array
    {
        $this->tables = array_fill_keys(self::TABLES, []);
        foreach (self::STATUSES as $id => $name) {
            $this->tables['job_statuses'][$id] = ['Id' => $id, 'Name' => $name];
        }
        foreach ($data['categories'] ?? [] as $category) {
            if ($id = $this->id($category)) {
                $this->tables['job_categories'][$id] = ['Id' => $id, 'Name' => $this->text($category['name'] ?? '')];
            }
        }
        $this->staff($data['staff'] ?? []);
        $this->tasks($data['tasks'] ?? []);
        $this->clients($data['clients'] ?? []);
        $this->jobs($data['jobs'] ?? []);
        $this->invoices($data['invoices'] ?? []);
        $this->time($data['timesheets'] ?? [], $data['invoice_time'] ?? []);

        return $this->tables;
    }

    private function staff(array $rows): void
    {
        foreach ($rows as $row) {
            if ($id = $this->id($row)) {
                $this->tables['staff'][$id] = [
                    'Id' => $id, 'Email' => $this->text($row['contactDetails']['email'] ?? ''),
                    'First Name' => $this->text($row['firstName'] ?? ''), 'Last Name' => $this->text($row['lastName'] ?? ''),
                    'Is Currently Working' => $this->text($row['currentlyWorking'] ?? true), 'Deleted At' => $this->text($row['deletedAt'] ?? ''),
                    'Base Rate' => $this->text($row['baseRate'] ?? ''),
                ];
            }
        }
    }

    private function tasks(array $rows): void
    {
        // Deleted tasks can share a name with a current one; WorkflowCraft needs task names to be unique.
        usort($rows, fn ($a, $b) => empty($b['deletedAt']) <=> empty($a['deletedAt']));
        foreach ($rows as $row) {
            if ($id = $this->id($row)) {
                $this->addTask($id, $this->text($row['name'] ?? ''), $row);
            }
        }
    }

    private function addTask(string $id, string $name, array $row = []): void
    {
        $names = array_map(fn ($task) => mb_strtolower($task['Name']), $this->tables['tasks']);
        $unique = $name === '' ? 'Task' : $name;
        for ($copy = 2; in_array(mb_strtolower($unique), $names, true); $copy++) {
            $unique = $name.' ('.$copy.')';
        }
        $this->tables['tasks'][$id] = [
            'Id' => $id, 'Name' => $unique, 'Billable Rate' => $this->text($row['billableRate'] ?? '0'),
            'Base Rate' => $this->text($row['baseRate'] ?? ''), 'Description' => $this->text($row['description'] ?? ''),
        ];
    }

    private function clients(array $rows): void
    {
        foreach ($rows as $row) {
            if (! $id = $this->id($row)) {
                continue;
            }
            $contact = $row['contactDetails'] ?? [];
            $billing = $row['billingDetails'] ?? [];
            $abn = '';
            foreach ($billing['taxNumbers'] ?? [] as $number) {
                if (preg_match('/\b(ABN|WPN)\b/i', (string) ($number['name'] ?? ''))) {
                    $abn = $this->text($number['number'] ?? '');
                }
            }
            $client = [
                'Id' => $id, 'Name' => $this->text($row['name'] ?? ''), 'Email' => $this->text($contact['email'] ?? ''),
                'Phone' => $this->text($contact['phone'] ?? ''), 'Fax' => $this->text($contact['fax'] ?? ''), 'Website' => $this->text($contact['website'] ?? ''),
                'Referral Source' => $this->text($row['referralSource'] ?? ''), 'ABN/WPN' => $abn, 'Balance Date' => $this->text($billing['balanceDate'] ?? ''),
                'Client Manager' => $this->text($row['clientManagerUUID'] ?? ''), 'Job Manager' => $this->text($row['jobManagerUUID'] ?? ''),
            ];
            if ($billing) {
                $client['Zero Rated GST'] = empty($billing['zeroRatedTaxRate']) ? '0' : '1';
            }
            $this->tables['clients'][$id] = $client;

            foreach (array_values($row['addresses'] ?? []) as $index => $address) {
                $type = $this->text($address['type'] ?? '') ?: 'Address';
                $this->tables['client_addresses'][$id.':'.$index] = [
                    'Id' => $id.':'.$index, 'Client Id' => $id, 'Type' => $type, 'Address/Mailing Line 1' => $this->text($address['address'] ?? ''),
                    'Address/Mailing City' => $this->text($address['city'] ?? ''), 'Address/Mailing State' => $this->text($address['state'] ?? ''),
                    'Address/Mailing Postcode' => $this->text($address['postalCode'] ?? ''), 'Address/Mailing Country' => $this->text($address['country'] ?? ''),
                ];
            }
            foreach ($row['contacts'] ?? [] as $person) {
                $name = trim($this->text($person['firstName'] ?? '').' '.$this->text($person['lastName'] ?? ''));
                if (! ($contactId = $this->id($person)) || $name === '') {
                    continue;
                }
                $this->tables['contacts'][$contactId] ??= [
                    'Id' => $contactId, 'Name' => $name, 'First Name' => $this->text($person['firstName'] ?? ''), 'Last Name' => $this->text($person['lastName'] ?? ''),
                    'Position' => $this->text($person['position'] ?? ''), 'Salutation' => $this->text($person['salutation'] ?? ''),
                ];
                $this->tables['client_contact'][] = ['Client Id' => $id, 'Contact Id' => $contactId];
            }
        }
    }

    private function jobs(array $rows): void
    {
        foreach ($rows as $row) {
            if (! ($id = $this->id($row)) || isset($this->tables['jobs'][$id])) {
                continue;
            }
            $this->tables['jobs'][$id] = [
                'Id' => $id, 'Name' => $this->text($row['name'] ?? ''), 'Job No' => $this->text($row['jobNumber'] ?? ''),
                'Client' => $this->text($row['clientUUID'] ?? ''), 'Status' => (string) $row['_status'], 'Description' => $this->text($row['description'] ?? ''),
                'Client Order Number' => $this->text($row['clientOrderNumber'] ?? ''), 'Category' => $this->text($row['jobCategoryUUID'] ?? ''),
                'Start Date (DD/MM/YYYY)' => $this->text($row['startDate'] ?? ''), 'Due Date (DD/MM/YYYY)' => $this->text($row['dueDate'] ?? ''),
                'Completed Date (DD/MM/YYYY)' => $this->text($row['completedDate'] ?? ''), 'Contact' => $this->text($row['clientContactUUID'] ?? ''),
                'Job Manager' => $this->text($row['jobManagerUUID'] ?? ''), 'Client Manager' => $this->text($row['clientManagerUUID'] ?? ''),
                'Priority' => $this->text($row['priority'] ?? ''), 'Budget' => $this->text($row['budget'] ?? ''),
                'Exclude from Estimated Billings' => $this->text($row['excludeEstimatedBillings'] ?? false),
            ];
            foreach ($row['phases'] ?? [] as $phase) {
                if ($phaseId = $this->id($phase)) {
                    $this->tables['job_phases'][$phaseId] = ['Id' => $phaseId, 'Job Id' => $id, 'Name' => $this->text($phase['name'] ?? ''), 'Description' => $this->text($phase['description'] ?? '')];
                }
            }
            foreach ($row['tasks'] ?? [] as $task) {
                if (! $taskId = $this->id($task)) {
                    continue;
                }
                $catalogue = $this->text($task['taskUUID'] ?? '') ?: 'job-task:'.$taskId;
                if (! isset($this->tables['tasks'][$catalogue])) {
                    $this->addTask($catalogue, $this->text($task['name'] ?? ''));
                }
                $this->tables['job_tasks'][$taskId] = [
                    'Id' => $taskId, 'Job Id' => $id, 'Task Id' => $catalogue, 'Label' => $this->text($task['label'] ?? ''),
                    'Custom Rate' => $this->text($task['customBillableRate'] ?? ''), 'Estimated Minutes' => $this->text($task['estimatedMinutes'] ?? ''),
                    'Billable' => $this->text($task['billable'] ?? true), 'Completed' => $this->text($task['completed'] ?? false),
                    'Description Text' => $this->text($task['description'] ?? ''),
                ];
                foreach ($task['staff'] ?? [] as $person) {
                    if ($staffId = $this->id($person)) {
                        $this->tables['job_task_staff'][] = ['Organization User Id' => $staffId, 'Job Task Id' => $taskId, 'Allocated Minutes' => $this->text($person['allocatedTime'] ?? '0')];
                    }
                }
            }
            foreach ($row['staffAssigned'] ?? [] as $person) {
                if ($staffId = $this->id($person)) {
                    $this->tables['job_staff'][] = ['Organization User Id' => $staffId, 'Job Id' => $id, 'Custom Rate' => $this->text($person['customBillableRate'] ?? '')];
                }
            }
            foreach ($row['notes'] ?? [] as $note) {
                $this->tables['job_notes'][] = [
                    'Job Id' => $id, 'Title' => $this->text($note['title'] ?? ''), 'Note' => $this->text($note['description'] ?? ''),
                    'Created At' => $this->text($note['createdAt'] ?? $note['date'] ?? ''), 'Organization User Id' => $this->text($note['createdByUUID'] ?? ''),
                ];
            }
            foreach ($row['costs'] ?? [] as $cost) {
                // Estimated costs are part of a quote, not money spent.
                if (($cost['actual'] ?? true) === false || ! $this->text($cost['date'] ?? '')) {
                    continue;
                }
                $this->tables['job_costs'][] = [
                    'Id' => $this->text($cost['uuid'] ?? ''), 'Job Id' => $id, 'Description' => $this->text($cost['name'] ?? '') ?: 'Cost',
                    'Date' => $this->text($cost['date']), 'Quantity' => $this->text($cost['quantity'] ?? '1'), 'Unit Cost' => $this->text($cost['unitCost'] ?? '0'),
                    'Unit Price' => $this->text($cost['unitPrice'] ?? '0'), 'Billable' => $this->text($cost['billable'] ?? true), 'Notes' => $this->text($cost['note'] ?? ''),
                ];
            }
        }
    }

    private function invoices(array $rows): void
    {
        foreach ($rows as $row) {
            if (! $id = $this->id($row)) {
                continue;
            }
            $status = strtolower($this->text($row['status'] ?? ''));
            $excluding = $this->text($row['amountExTax'] ?? '0') ?: '0';
            $including = $this->text($row['amountIncTax'] ?? $excluding) ?: $excluding;
            $this->tables['invoices'][$id] = [
                'Id' => $id, 'Client Id' => $this->text($row['clientUUID'] ?? ''),
                'Invoice Number' => $status === 'draft' ? 'Draft' : ($this->text($row['invoiceNumber'] ?? '') ?: 'Draft'),
                'Invoice Date' => $this->text($row['date'] ?? ''), 'Invoice Due Date' => $this->text($row['dueDate'] ?? ''),
                'Is Cancelled' => $status === 'cancelled' ? '1' : '0', 'Invoice Mode' => strtolower($this->text($row['mode'] ?? '')) === 'actual' ? 'Actual' : 'Quoted',
                'Approved Amount' => $excluding, 'Approved Amount Tax' => (string) BigDecimal::of($including)->minus($excluding),
                'Invoice Description' => $this->text($row['description'] ?? ''),
            ];
            foreach ($row['jobs'] ?? [] as $job) {
                $jobId = $this->id($job);
                $this->tables['invoice_job'][] = ['Invoice Id' => $id, 'Job Id' => $jobId];
                foreach ($job['tasks'] ?? [] as $task) {
                    $this->tables['invoice_task'][] = [
                        'Invoice Id' => $id, 'Task Id' => $this->text($task['taskUUID'] ?? ''), 'Job Task Id' => $this->text($task['jobTaskUUID'] ?? ''),
                        'Final Amount' => $this->text($task['amount'] ?? '0') ?: '0', 'Tax Rate1' => $this->taxRate($task['tax'] ?? []),
                        'Time' => $this->text($task['time'] ?? ''), 'Billable Rate' => $this->text($task['billableRate'] ?? ''),
                        'Label' => $this->text($task['label'] ?? '') ?: $this->text($task['name'] ?? ''), 'Invoice Task Description' => $this->text($task['description'] ?? ''),
                    ];
                }
                foreach ($job['costs'] ?? [] as $cost) {
                    $name = $this->text($cost['name'] ?? '');
                    $description = $this->text($cost['description'] ?? '');
                    $this->tables['invoice_costs'][] = [
                        'Invoice ID' => $id, 'Job ID' => $jobId, 'Job Cost Id' => $this->text($cost['jobCostUUID'] ?? ''),
                        'Invoice Cost Description' => $name ?: $description ?: 'Cost', 'Final Amount' => $this->text($cost['amount'] ?? '0') ?: '0',
                        'Tax Rate1' => $this->taxRate($cost['tax'] ?? []), 'Unit Price' => $this->text($cost['unitPrice'] ?? ''), 'Quantity' => $this->text($cost['quantity'] ?? ''),
                        'Invoice Cost Notes' => implode(' ', array_filter([$description !== $name ? $description : '', $this->text($cost['costNote'] ?? '')])),
                    ];
                }
            }
            foreach ($row['payments'] ?? [] as $payment) {
                $this->tables['payments'][] = [
                    'Invoice ID' => $id, 'Date' => $this->text($payment['date'] ?? ''), 'Amount' => $this->text($payment['amount'] ?? '0') ?: '0',
                    'Reference' => $this->text($payment['reference'] ?? ''),
                ];
            }
        }
    }

    private function time(array $rows, array $invoiceTime): void
    {
        $billedBy = [];
        foreach ($invoiceTime as $invoice => $entries) {
            foreach ($entries as $entry) {
                $billedBy[$entry] = (string) $invoice;
            }
        }
        foreach ($rows as $row) {
            if (! $id = $this->text($row['uuid'] ?? '')) {
                continue;
            }
            $staff = $this->text($row['staff'] ?? '');
            if ($staff !== '' && ! isset($this->tables['staff'][$staff])) {
                // Someone WorkflowMax no longer lists still owns their time, so they are offered in the staff list.
                $this->tables['staff'][$staff] = [
                    'Id' => $staff, 'Email' => '', 'First Name' => $this->text($row['firstName'] ?? ''), 'Last Name' => $this->text($row['lastName'] ?? '') ?: 'Former staff member',
                    'Is Currently Working' => '0', 'Deleted At' => '', 'Base Rate' => '',
                ];
            }
            $this->tables['api_time'][$id] = [
                'Id' => $id, 'Staff' => $staff, 'Job Id' => $this->text($row['job'] ?? ''), 'Job Task Id' => $this->text($row['jobTask'] ?? ''),
                'Date' => $this->text($row['date'] ?? ''), 'Minutes' => $this->text($row['time'] ?? ''), 'Note' => $this->text($row['note'] ?? '', false),
                'Billable' => $this->text($row['billable'] ?? true), 'Invoice Id' => $this->text($row['invoice'] ?? '') ?: ($billedBy[$id] ?? ''),
                'Base Rate' => $this->text($row['baseRate'] ?? ''), 'Charge Rate' => $this->text($row['chargeRate'] ?? ''),
            ];
        }
    }

    /** WorkflowMax lists taxes per line; GST is the first. Rates given as fractions (0.1) are turned into percentages. */
    private function taxRate(mixed $taxes): string
    {
        $rate = is_array($taxes) && isset($taxes[0]['taxRate']) && is_numeric($taxes[0]['taxRate']) ? (float) $taxes[0]['taxRate'] : 0.0;

        return $this->text($rate > 0 && $rate < 1 ? $rate * 100 : $rate);
    }

    private function id(mixed $row): string
    {
        return is_array($row) ? $this->text($row['uuid'] ?? '') : '';
    }

    /** Values as an export would hold them: text, numbers without exponents, and 1 or 0 for yes and no. */
    private function text(mixed $value, bool $trim = true): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.') ?: '0',
            is_string($value) => $trim ? trim($value) : $value,
            default => '',
        };
    }
}
