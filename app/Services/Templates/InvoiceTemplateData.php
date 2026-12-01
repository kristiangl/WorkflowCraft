<?php

namespace App\Services\Templates;

use App\Models\Client;
use App\Models\CustomField;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Organisation;
use App\Services\InvoiceDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The merge fields available to invoice templates. Names follow WorkflowMax's, so existing WorkflowMax
 * Word templates work unchanged, and add the fields WorkflowMax could not print.
 */
class InvoiceTemplateData
{
    /** @return array<string, array<string, string>> group → field → description, for the field reference */
    public static function catalogue(): array
    {
        return [
            'Invoice' => [
                'InvoiceNumber' => 'Invoice number', 'InvoiceTitle' => '“Tax invoice” when GST applies, otherwise “Invoice”',
                'InvoiceDate' => 'Invoice date', 'InvoiceDueDate' => 'Due date', 'InvoiceCutoffDate' => 'Billing cut-off date (the invoice date if none)',
                'InvoiceDescription' => 'Invoice description', 'InvoiceStatus' => 'Draft, Approved, Paid or Void',
                'InvoiceSubTotal' => 'Total before GST', 'InvoiceTaxTotal' => 'GST', 'InvoiceTotal' => 'Total including GST',
                'InvoiceAmountPaid' => 'Payments received', 'InvoiceAmountDue' => 'Balance due', 'InvoiceTotalHours' => 'Hours billed',
                'PreferenceTaxName' => 'Tax name (GST)', 'PaymentAdviceHeading' => 'Payment advice heading from Settings',
                'PaymentAdviceText' => 'Payment advice from Settings',
                'Today' => 'Today’s date',
            ],
            'Client' => [
                'ClientName' => 'Client name', 'ClientABN' => 'Client ABN', 'ClientACN' => 'Client ACN', 'ClientEmail' => 'Client email',
                'ClientPhone' => 'Client phone', 'ClientWebsite' => 'Client website',
                'ClientBillingAddress' => 'Postal address, or physical address if there is none', 'ClientPostalAddress' => 'Postal address',
                'ClientPhysicalAddress' => 'Physical address', 'ClientCustom <field name>' => 'A client custom field, e.g. ClientCustom Professional Fee',
            ],
            'Contact' => [
                'ContactName' => 'Job contact’s name', 'ContactFirstName' => 'First name', 'ContactLastName' => 'Last name',
                'ContactPosition' => 'Position', 'ContactSalutation' => 'Salutation', 'ContactAddressee' => 'Addressee',
                'ContactEmail' => 'Email', 'ContactPhone' => 'Phone', 'ContactMobile' => 'Mobile',
            ],
            'Job' => [
                'JobNumber' => 'Job number', 'JobName' => 'Job name', 'JobDescription' => 'Job description', 'OrderNumber' => 'Client order number',
                'JobCategory' => 'Category', 'JobManager' => 'Job manager', 'JobStartDate' => 'Start date', 'JobDueDate' => 'Due date',
                'JobBudget' => 'Budget amount', 'JobCustom <field name>' => 'A job custom field',
            ],
            'Your organisation' => [
                'OrganisationName' => 'Organisation name', 'OrganisationABN' => 'Organisation ABN', 'OrganisationAddress' => 'Organisation address',
            ],
            'Repeating rows: TableStart:Task … TableEnd:Task' => [
                'Description' => 'Task name and label', 'Name' => 'Task name', 'Label' => 'Task label', 'Note' => 'Line note',
                'TimeDecimal' => 'Hours, e.g. 7.50', 'Time' => 'Hours and minutes, e.g. 7:30', 'Rate' => 'Hourly rate', 'Amount' => 'Amount before GST',
                'AmountIncludingTax' => 'Amount including GST', 'TaxRate' => 'GST rate',
            ],
            'Repeating rows: TableStart:Time … TableEnd:Time (each billed time entry)' => [
                'Name' => 'Staff member', 'Date' => 'Date worked', 'Task' => 'Task', 'Note' => 'Time entry note', 'TimeDecimal' => 'Hours',
                'Time' => 'Hours and minutes', 'Rate' => 'Hourly rate', 'Amount' => 'Amount before GST',
            ],
            'Repeating rows: TableStart:Cost … TableEnd:Cost' => [
                'Description' => 'Cost description', 'Note' => 'Note', 'Quantity' => 'Quantity', 'Rate' => 'Unit price', 'Amount' => 'Amount before GST',
                'AmountIncludingTax' => 'Amount including GST', 'TaxRate' => 'GST rate',
            ],
            'Repeating rows: TableStart:Item … TableEnd:Item (every line)' => [
                'Description' => 'Line description', 'Amount' => 'Amount before GST', 'AmountIncludingTax' => 'Amount including GST', 'TaxRate' => 'GST rate',
            ],
            'Repeating rows: TableStart:Payment … TableEnd:Payment' => [
                'Date' => 'Payment date', 'Amount' => 'Amount', 'Reference' => 'Reference',
            ],
        ];
    }

    /** @return array{fields: array<string, mixed>, tables: array<string, list<array<string, mixed>>>} */
    public function build(Invoice $invoice): array
    {
        $invoice->loadMissing('items.jobTask.task', 'items.entry.week.user', 'items.entry.assignment.task', 'items.expense', 'payments',
            'job.client.addresses', 'job.client.customFieldValues', 'job.contact', 'job.manager', 'job.customFieldValues');
        $job = $invoice->job;
        $client = $job?->client ?? Client::where('name', $invoice->client_name)->with('addresses', 'customFieldValues')->first();
        $contact = $job?->contact;
        $totals = $invoice->totals();
        $paid = (int) $invoice->payments->sum('amount_cents');
        $address = fn (string $type) => $client?->addresses->firstWhere('type', $type);
        $billing = $address('postal') ?? $address('physical');
        $multiline = fn ($address) => $address ? implode("\n", array_filter([$address->line1, trim($address->city.' '.$address->state.' '.$address->postcode),
            $address->country && strcasecmp($address->country, 'Australia') !== 0 ? $address->country : null])) : null;
        $date = fn ($value) => $value ? CarbonImmutable::parse($value) : null;
        $minutes = (int) $invoice->items->sum(fn (InvoiceItem $item) => $this->minutes($item) ?? 0);

        $fields = [
            'InvoiceNumber' => $invoice->number(), 'InvoiceTitle' => $invoice->title(), 'InvoiceDate' => $date($invoice->invoice_date),
            'InvoiceDueDate' => $date($invoice->due_date), 'InvoiceCutoffDate' => $date($invoice->cutoff_date ?? $invoice->invoice_date),
            'InvoiceDescription' => $invoice->description, 'InvoiceStatus' => ucfirst($invoice->status),
            'InvoiceSubTotal' => $this->money($totals['subtotal']), 'InvoiceTaxTotal' => $this->money($totals['gst']),
            'InvoiceTotal' => $this->money($totals['total']), 'InvoiceAmountPaid' => $this->money($paid),
            'InvoiceAmountDue' => $this->money($invoice->status === 'void' ? 0 : $totals['total'] - $paid),
            'InvoiceTotalHours' => $this->hours($minutes), 'PreferenceTaxName' => 'GST',
            'PaymentAdviceText' => Organisation::current()->payment_instructions,
            'PaymentAdviceHeading' => Organisation::option('payment_advice_heading'), 'Today' => CarbonImmutable::now(Organisation::timezone()),
            'ClientName' => $invoice->client_name, 'ClientABN' => InvoiceDocument::formatAbn($client?->abn), 'ClientACN' => $client?->acn,
            'ClientEmail' => $client?->email, 'ClientPhone' => $client?->phone, 'ClientWebsite' => $client?->website,
            'ClientBillingAddress' => $multiline($billing), 'ClientPostalAddress' => $multiline($address('postal')),
            'ClientPhysicalAddress' => $multiline($address('physical')),
            'ContactName' => $contact?->name, 'ContactFirstName' => $contact?->first_name, 'ContactLastName' => $contact?->last_name,
            'ContactPosition' => $contact?->position, 'ContactSalutation' => $contact?->salutation, 'ContactAddressee' => $contact?->addressee,
            'ContactEmail' => $contact?->email, 'ContactPhone' => $contact?->phone, 'ContactMobile' => $contact?->mobile,
            'JobNumber' => $job?->job_number, 'JobName' => $job?->name, 'JobDescription' => $job?->description,
            'OrderNumber' => $job?->client_order_number, 'JobCategory' => $job?->category, 'JobManager' => $job?->manager?->name,
            'JobStartDate' => $job?->start_date, 'JobDueDate' => $job?->due_date,
            'JobBudget' => $job?->budget_amount !== null ? number_format((float) $job->budget_amount, 2) : null,
            // Older invoices did not record these, so fall back to the organisation's current details.
            'OrganisationName' => $invoice->organisation_name, 'OrganisationABN' => InvoiceDocument::formatAbn($invoice->organisation_abn ?? Organisation::current()->abn),
            'OrganisationAddress' => $invoice->organisation_address ?? Organisation::current()->address,
        ];
        // Every custom field is available, even when this client or job has no value, so templates do not report it as unknown.
        foreach (CustomField::all() as $field) {
            $fields['ClientCustom '.$field->name] = null;
            $fields['JobCustom '.$field->name] = null;
        }
        // Templates written around WorkflowMax's missing fields keep working: ClientCustom ABN falls back to the client's ABN.
        foreach (['ABN' => 'ClientABN', 'ACN' => 'ClientACN', 'Email' => 'ClientEmail', 'Phone' => 'ClientPhone', 'Website' => 'ClientWebsite'] as $custom => $field) {
            if (! array_key_exists('ClientCustom '.$custom, $fields)) {
                $fields['ClientCustom '.$custom] = $fields[$field];
            }
        }
        foreach ($client?->customFieldValues ?? [] as $value) {
            $fields['ClientCustom '.$value->field->name] = $value->value;
        }
        foreach ($job?->customFieldValues ?? [] as $value) {
            $fields['JobCustom '.$value->field->name] = $value->value;
        }

        return ['fields' => $fields, 'tables' => [
            'Task' => $this->tasks($invoice->items->filter(fn (InvoiceItem $item) => in_array($item->lineKind(), ['task', 'time'], true))),
            'Time' => $this->time($invoice),
            'Cost' => $invoice->items->filter(fn (InvoiceItem $item) => $item->lineKind() === 'cost')->map(fn (InvoiceItem $item) => [
                'Description' => $item->expense?->description ?? $item->description, 'Note' => $item->note,
                'Quantity' => $item->quantity !== null ? rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ''), '0'), '.') : '1',
                'Rate' => $item->unit_cents !== null ? $this->money($item->unit_cents) : $this->money($item->amount_cents),
                'Amount' => $this->money($item->amount_cents), 'AmountIncludingTax' => $this->money($this->withTax($item)), 'TaxRate' => $item->gst_rate.'%',
            ])->values()->all(),
            'Item' => $invoice->items->map(fn (InvoiceItem $item) => [
                'Description' => $item->description, 'Amount' => $this->money($item->amount_cents),
                'AmountIncludingTax' => $this->money($this->withTax($item)), 'TaxRate' => $item->gst_rate.'%',
            ])->values()->all(),
            'Payment' => $invoice->payments->map(fn ($payment) => [
                'Date' => $payment->paid_on, 'Amount' => $this->money($payment->amount_cents), 'Reference' => $payment->reference,
            ])->values()->all(),
        ]];
    }

    /** The time entries an invoice billed, one row each. */
    private function time(Invoice $invoice): array
    {
        $linked = $invoice->items->filter(fn (InvoiceItem $item) => $item->entry);
        if ($linked->isNotEmpty()) {
            return $linked->map(fn (InvoiceItem $item) => [
                'Name' => $item->entry->week?->user?->name, 'Date' => $item->entry->entry_date, 'Task' => $item->entry->assignment?->task?->name,
                'Note' => $item->entry->notes, 'TimeDecimal' => $this->hours($this->minutes($item)), 'Time' => $this->clock($this->minutes($item)),
                'Rate' => $item->unit_cents !== null ? $this->money($item->unit_cents) : null, 'Amount' => $this->money($item->amount_cents),
            ])->values()->all();
        }

        return $this->importedTime($invoice);
    }

    /**
     * WorkflowMax exports do not say which time each invoice billed, so an imported invoice's time lines are matched to
     * the imported billable time on the same job tasks, dated after the job's previous invoice up to this one.
     */
    private function importedTime(Invoice $invoice): array
    {
        $lines = $invoice->items->filter(fn (InvoiceItem $item) => $item->lineKind() === 'task' && $item->job_task_id && $item->minutes > 0);
        if ($lines->isEmpty() || ! $invoice->work_job_id) {
            return [];
        }
        $until = ($invoice->cutoff_date ?? $invoice->invoice_date)->toDateString();
        $previous = Invoice::where('work_job_id', $invoice->work_job_id)->whereKeyNot($invoice->id)->where('status', '!=', 'void')
            ->whereDate('invoice_date', '<', $invoice->invoice_date->toDateString())->orderByDesc('invoice_date')->first();
        $from = $previous ? ($previous->cutoff_date ?? $previous->invoice_date)->toDateString() : null;
        $rates = $lines->groupBy('job_task_id')->map(fn (Collection $group) => $group->first()->unit_cents);

        return HistoricalTimeEntry::with(['user', 'assignment.task'])
            ->whereIn('job_task_id', $rates->keys())->where('is_billable', true)
            ->whereDate('entry_date', '<=', $until)->when($from, fn ($query) => $query->whereDate('entry_date', '>', $from))
            ->orderBy('entry_date')->orderBy('id')->get()
            ->map(function (HistoricalTimeEntry $entry) use ($rates) {
                $rate = $rates[$entry->job_task_id];

                return [
                    'Name' => $entry->user?->name, 'Date' => $entry->entry_date, 'Task' => $entry->assignment?->task?->name, 'Note' => $entry->notes,
                    'TimeDecimal' => $this->hours($entry->minutes), 'Time' => $this->clock($entry->minutes),
                    'Rate' => $rate !== null ? $this->money($rate) : null,
                    'Amount' => $rate !== null ? $this->money((int) round($entry->minutes * $rate / 60)) : null,
                ];
            })->values()->all();
    }

    /** One row per task: time lines for the same job task and rate are combined, as WorkflowMax does. */
    private function tasks(Collection $items): array
    {
        $groups = $items->groupBy(fn (InvoiceItem $item) => $item->job_task_id
            ? $item->job_task_id.'|'.$item->unit_cents.'|'.$item->gst_rate
            : 'line'.$item->id);

        return $groups->map(function (Collection $lines) {
            $first = $lines->first();
            $task = $first->jobTask;
            $minutes = $lines->contains(fn ($line) => $this->minutes($line) !== null) ? (int) $lines->sum(fn ($line) => $this->minutes($line) ?? 0) : null;
            $amount = (int) $lines->sum('amount_cents');
            $name = $task?->task?->name ?? $first->description;
            $notes = $lines->pluck('note')->filter()->unique()->implode("\n");

            return [
                'Description' => $task ? implode(' – ', array_filter([$name, $task->label])) : $first->description, 'Name' => $name,
                'Label' => $task?->label, 'Note' => $notes !== '' && $first->lineKind() === 'task' ? $notes : null,
                'TimeDecimal' => $this->hours($minutes), 'Time' => $this->clock($minutes),
                'Rate' => $first->unit_cents !== null ? $this->money($first->unit_cents) : null, 'Amount' => $this->money($amount),
                'AmountIncludingTax' => $this->money($amount + intdiv($amount * $first->gst_rate + ($amount >= 0 ? 50 : -50), 100)),
                'TaxRate' => $first->gst_rate.'%',
            ];
        })->values()->all();
    }

    private function minutes(InvoiceItem $item): ?int
    {
        return $item->minutes ?? ($item->entry ? (int) round((float) $item->entry->hours * 60) : null);
    }

    private function withTax(InvoiceItem $item): int
    {
        return $item->amount_cents + intdiv($item->amount_cents * $item->gst_rate + ($item->amount_cents >= 0 ? 50 : -50), 100);
    }

    private function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').number_format(abs($cents) / 100, 2);
    }

    private function hours(?int $minutes): ?string
    {
        return $minutes === null ? null : number_format($minutes / 60, 2);
    }

    private function clock(?int $minutes): ?string
    {
        return $minutes === null ? null : intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
