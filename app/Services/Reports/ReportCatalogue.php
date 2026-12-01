<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TimesheetEntry;
use App\Models\WorkJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Report types and their fields. Each field has a label, a value type (text, number, money in cents,
 * hours in minutes, date, yes/no) and a resolver that reads it from one source row.
 */
class ReportCatalogue
{
    public const TYPES = ['invoices' => 'Invoices', 'time' => 'Time', 'expenses' => 'Costs', 'jobs' => 'Jobs', 'clients' => 'Clients', 'payments' => 'Payments'];

    public const OPERATORS = [
        'equals' => 'equals', 'not_equals' => 'does not equal', 'contains' => 'contains', 'less' => 'less than', 'greater' => 'greater than',
        'less_or_equal' => 'less than or equal to', 'greater_or_equal' => 'greater than or equal to', 'empty' => 'is empty', 'not_empty' => 'is not empty',
    ];

    public const PRESETS = [
        'all' => 'All dates', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter',
        'this_fy' => 'This financial year', 'last_fy' => 'Last financial year', 'last_12_months' => 'Last 12 months', 'custom' => 'Custom dates',
    ];

    /** @return array<string, array{label: string, type: string, value: \Closure}> */
    public function fields(string $type): array
    {
        $f = fn (string $label, string $kind, \Closure $value) => ['label' => $label, 'type' => $kind, 'value' => $value];
        $client = fn ($job) => [
            'client' => $f('Client', 'text', fn ($r) => $job($r)?->client?->name),
            'client_email' => $f('Client email', 'text', fn ($r) => $job($r)?->client?->email),
            'client_abn' => $f('Client ABN', 'text', fn ($r) => $job($r)?->client?->abn),
        ];
        $jobFields = fn ($job) => [
            'job_number' => $f('Job number', 'text', fn ($r) => $job($r)?->job_number),
            'job_name' => $f('Job name', 'text', fn ($r) => $job($r)?->name),
            'job_manager' => $f('Job manager', 'text', fn ($r) => $job($r)?->manager?->name),
            'job_category' => $f('Job category', 'text', fn ($r) => $job($r)?->category),
        ];

        return match ($type) {
            'invoices' => [
                'number' => $f('Invoice number', 'text', fn (Invoice $r) => $r->number()),
                'date' => $f('Invoice date', 'date', fn (Invoice $r) => $r->invoice_date?->toDateString()),
                'due_date' => $f('Due date', 'date', fn (Invoice $r) => $r->due_date?->toDateString()),
                'status' => $f('Status', 'text', fn (Invoice $r) => $r->status === 'approved' ? 'Unpaid' : ucfirst($r->status)),
                'description' => $f('Description', 'text', fn (Invoice $r) => $r->description),
                'client' => $f('Client', 'text', fn (Invoice $r) => $r->client_name),
                'client_email' => $f('Client email', 'text', fn (Invoice $r) => $r->job?->client?->email),
                'client_abn' => $f('Client ABN', 'text', fn (Invoice $r) => $r->job?->client?->abn),
                ...$jobFields(fn (Invoice $r) => $r->job),
                'subtotal' => $f('Amount (ex GST)', 'money', fn (Invoice $r) => $r->totals()['subtotal']),
                'gst' => $f('GST', 'money', fn (Invoice $r) => $r->totals()['gst']),
                'total' => $f('Amount (incl GST)', 'money', fn (Invoice $r) => $r->totals()['total']),
                'paid' => $f('Amount paid', 'money', fn (Invoice $r) => (int) $r->payments->sum('amount_cents')),
                'outstanding' => $f('Amount outstanding (incl GST)', 'money', fn (Invoice $r) => $r->balanceCents()),
                'days_overdue' => $f('Days overdue', 'number', fn (Invoice $r) => $r->status === 'approved' && $r->due_date && $r->due_date->isPast()
                    ? (int) $r->due_date->diffInDays(CarbonImmutable::now(Organisation::timezone())->startOfDay()) : 0),
                'last_payment' => $f('Last payment date', 'date', fn (Invoice $r) => $r->payments->max(fn ($payment) => $payment->paid_on?->toDateString())),
            ],
            'time' => [
                'date' => $f('Date', 'date', fn ($r) => $r['date']),
                'staff' => $f('Staff', 'text', fn ($r) => $r['staff']),
                ...$client(fn ($r) => $r['job']),
                ...$jobFields(fn ($r) => $r['job']),
                'task' => $f('Task', 'text', fn ($r) => $r['task']),
                'label' => $f('Task label', 'text', fn ($r) => $r['label']),
                'hours' => $f('Time', 'hours', fn ($r) => $r['minutes']),
                'billable_hours' => $f('Billable time', 'hours', fn ($r) => $r['billable'] ? $r['minutes'] : 0),
                'billable' => $f('Billable', 'bool', fn ($r) => $r['billable']),
                'status' => $f('Status', 'text', fn ($r) => $r['status']),
                'source' => $f('Source', 'text', fn ($r) => $r['source']),
                'cost' => $f('Labour cost', 'money', fn ($r) => $r['cost']),
                'charge' => $f('Charge-out', 'money', fn ($r) => $r['charge']),
                'invoice' => $f('Invoice number', 'text', fn ($r) => $r['invoice']),
                'note' => $f('Note', 'text', fn ($r) => $r['note']),
            ],
            'expenses' => [
                'date' => $f('Date', 'date', fn (JobExpense $r) => $r->expense_date?->toDateString()),
                'staff' => $f('Submitted by', 'text', fn (JobExpense $r) => $r->author?->name),
                ...$client(fn (JobExpense $r) => $r->job),
                ...$jobFields(fn (JobExpense $r) => $r->job),
                'description' => $f('Description', 'text', fn (JobExpense $r) => $r->description),
                'supplier' => $f('Supplier', 'text', fn (JobExpense $r) => $r->supplier),
                'cost' => $f('Cost', 'money', fn (JobExpense $r) => (int) round((float) $r->cost_amount * 100)),
                'charge' => $f('Charge-out', 'money', fn (JobExpense $r) => (int) round((float) $r->billable_amount * 100)),
                'billable' => $f('Billable', 'bool', fn (JobExpense $r) => $r->is_billable),
                'status' => $f('Status', 'text', fn (JobExpense $r) => ucfirst($r->status)),
                'invoiced' => $f('Invoiced', 'bool', fn (JobExpense $r) => $r->invoice_id !== null),
            ],
            'jobs' => [
                'number' => $f('Job number', 'text', fn (WorkJob $r) => $r->job_number),
                'name' => $f('Job name', 'text', fn (WorkJob $r) => $r->name),
                'client' => $f('Client', 'text', fn (WorkJob $r) => $r->client?->name),
                'manager' => $f('Job manager', 'text', fn (WorkJob $r) => $r->manager?->name),
                'category' => $f('Category', 'text', fn (WorkJob $r) => $r->category),
                'state' => $f('State', 'text', fn (WorkJob $r) => ucfirst(str_replace('_', ' ', $r->state))),
                'start_date' => $f('Start date', 'date', fn (WorkJob $r) => $r->start_date?->toDateString()),
                'due_date' => $f('Due date', 'date', fn (WorkJob $r) => $r->due_date?->toDateString()),
                'order_number' => $f('Client order number', 'text', fn (WorkJob $r) => $r->client_order_number),
                'budget_amount' => $f('Budget amount', 'money', fn (WorkJob $r) => $r->budget_amount !== null ? (int) round((float) $r->budget_amount * 100) : null),
                'budget_hours' => $f('Budget hours', 'hours', fn (WorkJob $r) => $r->budget_hours !== null ? (int) round((float) $r->budget_hours * 60) : null),
                'estimated_hours' => $f('Estimated time', 'hours', fn (WorkJob $r) => (int) round($r->jobTasks->sum(fn ($task) => (float) $task->estimated_hours * 60))),
                'actual_hours' => $f('Actual time', 'hours', fn (WorkJob $r) => $r->report_minutes ?? 0),
                'invoiced' => $f('Invoiced (ex GST)', 'money', fn (WorkJob $r) => (int) $r->invoices->where('status', '!=', 'void')->sum(fn ($invoice) => $invoice->totals()['subtotal'])),
                'paid' => $f('Paid', 'money', fn (WorkJob $r) => (int) $r->invoices->where('status', '!=', 'void')->sum(fn ($invoice) => $invoice->payments->sum('amount_cents'))),
                'outstanding' => $f('Outstanding (incl GST)', 'money', fn (WorkJob $r) => (int) $r->invoices->where('status', 'approved')->sum(fn ($invoice) => $invoice->balanceCents())),
            ],
            'clients' => [
                'name' => $f('Client', 'text', fn (Client $r) => $r->name),
                'email' => $f('Email', 'text', fn (Client $r) => $r->email),
                'phone' => $f('Phone', 'text', fn (Client $r) => $r->phone),
                'abn' => $f('ABN', 'text', fn (Client $r) => $r->abn),
                'address' => $f('Address', 'text', fn (Client $r) => ($r->addresses->firstWhere('type', 'postal') ?? $r->addresses->first())?->formatted()),
                'contacts' => $f('Contacts', 'number', fn (Client $r) => $r->contacts->count()),
                'jobs' => $f('Jobs', 'number', fn (Client $r) => $r->jobs->count()),
                'active_jobs' => $f('Active jobs', 'number', fn (Client $r) => $r->jobs->where('state', 'active')->count()),
                'invoiced' => $f('Invoiced (ex GST)', 'money', fn (Client $r) => (int) $r->jobs->flatMap->invoices->where('status', '!=', 'void')->sum(fn ($invoice) => $invoice->totals()['subtotal'])),
                'outstanding' => $f('Outstanding (incl GST)', 'money', fn (Client $r) => (int) $r->jobs->flatMap->invoices->where('status', 'approved')->sum(fn ($invoice) => $invoice->balanceCents())),
            ],
            'payments' => [
                'date' => $f('Payment date', 'date', fn (InvoicePayment $r) => $r->paid_on?->toDateString()),
                'invoice' => $f('Invoice number', 'text', fn (InvoicePayment $r) => $r->invoice?->number()),
                'client' => $f('Client', 'text', fn (InvoicePayment $r) => $r->invoice?->client_name),
                ...$jobFields(fn (InvoicePayment $r) => $r->invoice?->job),
                'amount' => $f('Amount', 'money', fn (InvoicePayment $r) => $r->amount_cents),
                'reference' => $f('Reference', 'text', fn (InvoicePayment $r) => $r->reference),
            ],
            default => throw new \InvalidArgumentException('Unknown report type.'),
        };
    }

    /** The field each type's date range applies to, or null when it has none. */
    public function dateField(string $type): ?string
    {
        return ['invoices' => 'date', 'time' => 'date', 'expenses' => 'date', 'jobs' => 'start_date', 'payments' => 'date'][$type] ?? null;
    }

    /** Source rows for a type within a date range (inclusive, Y-m-d). */
    public function rows(string $type, ?string $from, ?string $to): Collection
    {
        $between = fn ($query, string $column) => $query->when($from, fn ($q) => $q->whereDate($column, '>=', $from))->when($to, fn ($q) => $q->whereDate($column, '<=', $to));

        return match ($type) {
            'invoices' => $between(Invoice::with('items', 'payments', 'job.client', 'job.manager'), 'invoice_date')->orderBy('invoice_date')->orderBy('id')->limit(20001)->get(),
            'time' => $this->timeRows($from, $to),
            'expenses' => $between(JobExpense::with('author', 'job.client', 'job.manager'), 'expense_date')->orderBy('expense_date')->orderBy('id')->limit(20001)->get(),
            'jobs' => $this->jobRows($between),
            'clients' => Client::with('addresses', 'contacts', 'jobs.invoices.items', 'jobs.invoices.payments')->orderBy('name')->limit(20001)->get(),
            'payments' => $between(InvoicePayment::whereHas('invoice')->with('invoice.job'), 'paid_on')->orderBy('paid_on')->orderBy('id')->limit(20001)->get(),
        };
    }

    private function jobRows(\Closure $between): Collection
    {
        $jobs = $between(WorkJob::with('client', 'manager', 'jobTasks', 'invoices.items', 'invoices.payments'), 'start_date')->orderBy('job_number')->limit(20001)->get();
        $taskJobs = $jobs->flatMap->jobTasks->pluck('work_job_id', 'id');
        $minutes = [];
        TimesheetEntry::whereIn('job_task_id', $taskJobs->keys())->whereHas('week', fn ($week) => $week->where('status', 'approved'))
            ->get(['job_task_id', 'hours'])->each(function ($entry) use (&$minutes, $taskJobs) {
                $minutes[$taskJobs[$entry->job_task_id]] = ($minutes[$taskJobs[$entry->job_task_id]] ?? 0) + (int) round((float) $entry->hours * 60);
            });
        HistoricalTimeEntry::whereIn('job_task_id', $taskJobs->keys())->get(['job_task_id', 'minutes'])->each(function ($entry) use (&$minutes, $taskJobs) {
            $minutes[$taskJobs[$entry->job_task_id]] = ($minutes[$taskJobs[$entry->job_task_id]] ?? 0) + $entry->minutes;
        });

        return $jobs->each(fn (WorkJob $job) => $job->setAttribute('report_minutes', $minutes[$job->id] ?? 0));
    }

    private function timeRows(?string $from, ?string $to): Collection
    {
        $rates = OrganisationMembership::where('organisation_id', Organisation::currentId())->pluck('base_pay_rate', 'user_id');
        $between = fn ($query) => $query->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to));
        $entries = $between(TimesheetEntry::whereHas('week')->whereHas('assignment.job')
            ->with('week.user', 'assignment.task', 'assignment.job.client', 'assignment.job.manager'))->limit(20001)->get();
        $invoices = Invoice::whereIn('id', $entries->pluck('invoice_id')->filter())->get()->keyBy('id');
        $timesheets = $entries->map(fn (TimesheetEntry $entry) => [
            'date' => $entry->entry_date->toDateString(), 'staff' => $entry->week->user?->name, 'job' => $entry->assignment->job,
            'task' => $entry->assignment->task?->name, 'label' => $entry->assignment->label, 'minutes' => (int) round((float) $entry->hours * 60),
            'billable' => $entry->is_billable, 'status' => ucfirst($entry->week->status), 'source' => 'Timesheet',
            'cost' => (int) round((float) $entry->labourCost() * 100), 'charge' => (int) round((float) $entry->chargeOut() * 100),
            'invoice' => $entry->invoice_id ? $invoices[$entry->invoice_id]?->number() : null, 'note' => $entry->notes,
        ]);
        $imported = $between(HistoricalTimeEntry::whereHas('assignment.job')->with('user', 'assignment.task', 'assignment.job.client', 'assignment.job.manager'))
            ->limit(20001)->get()->map(function (HistoricalTimeEntry $entry) use ($rates) {
                $rate = $entry->assignment->billable() ? (float) $entry->assignment->effectiveBillableRate() : 0;

                return [
                    'date' => $entry->entry_date->toDateString(), 'staff' => $entry->user?->name, 'job' => $entry->assignment->job,
                    'task' => $entry->assignment->task?->name, 'label' => $entry->assignment->label, 'minutes' => $entry->minutes,
                    'billable' => $entry->is_billable, 'status' => 'Imported', 'source' => 'Imported',
                    'cost' => (int) round($entry->minutes / 60 * (float) ($rates[$entry->user_id] ?? 0) * 100),
                    'charge' => $entry->is_billable ? (int) round($entry->minutes / 60 * $rate * 100) : 0, 'invoice' => null, 'note' => $entry->notes,
                ];
            });

        return $timesheets->concat($imported)->sortBy('date')->values();
    }

    /** @return array{0: ?string, 1: ?string} the date range for a preset */
    public function range(string $preset, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::now(Organisation::timezone())->startOfDay();
        $fyStart = $today->month >= 7 ? $today->setDate($today->year, 7, 1) : $today->setDate($today->year - 1, 7, 1);

        return match ($preset) {
            'this_month' => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'this_quarter' => [$today->startOfQuarter()->toDateString(), $today->endOfQuarter()->toDateString()],
            'this_fy' => [$fyStart->toDateString(), $fyStart->addYear()->subDay()->toDateString()],
            'last_fy' => [$fyStart->subYear()->toDateString(), $fyStart->subDay()->toDateString()],
            'last_12_months' => [$today->subYear()->addDay()->toDateString(), $today->toDateString()],
            'custom' => [$from ?: null, $to ?: null],
            default => [null, null],
        };
    }
}
