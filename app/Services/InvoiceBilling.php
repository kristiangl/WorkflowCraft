<?php

namespace App\Services;

use App\Http\Controllers\SettingsController;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Models\WorkJob;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceBilling
{
    public function eligible(WorkJob $job, string $cutoff): array
    {
        $time = TimesheetEntry::whereNull('invoice_id')->where('is_billable', true)->whereDate('entry_date', '<=', $cutoff)
            ->whereHas('assignment.job', fn ($query) => $query->whereKey($job->id))
            ->whereHas('week', fn ($query) => $query->where('status', 'approved'));

        $expenses = JobExpense::where('work_job_id', $job->id)->whereNull('invoice_id')->where('is_billable', true)
            ->where('status', 'approved')->whereDate('expense_date', '<=', $cutoff);

        return [$time, $expenses];
    }

    public function create(WorkJob $job, User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($job, $user, $data) {
            $organisation = Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
            $existing = Invoice::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->work_job_id === $job->id, 409);

                return $existing;
            }

            Organisation::assertUnlocked('period_lock_date', $data['invoice_date'], 'invoice_date', 'Invoices dated');
            $mode = $job->billing_type === 'fixed_fee' ? 'fixed' : 'actual';
            $invoice = Invoice::create([
                'work_job_id' => $job->id, 'created_by' => $user->id, 'request_key' => $data['request_key'],
                // The organisation row is locked above, so each organisation gets its own gap-free sequence.
                'number' => (int) Invoice::max('number') + 1,
                'reference' => $this->nextReference($organisation, $data['invoice_date']),
                'client_name' => $job->client->name, 'organisation_name' => $organisation->name ?? config('app.name'),
                'organisation_abn' => $organisation->abn, 'organisation_address' => $organisation->address,
                'mode' => $mode, 'cutoff_date' => $data['cutoff_date'] ?? null,
                'invoice_date' => $data['invoice_date'], 'due_date' => $data['due_date'],
            ]);

            if ($mode === 'fixed') {
                $invoice->items()->create([
                    'kind' => 'task', 'description' => $data['milestone'], 'amount_cents' => $this->cents($data['amount']), 'gst_rate' => $data['gst_rate'],
                ]);

                return $invoice;
            }

            [$time, $expenses] = $this->eligible($job, $data['cutoff_date']);
            $entries = $time->with('assignment.task', 'week.user')->orderBy('id')->lockForUpdate()->get();
            $costs = $expenses->orderBy('id')->lockForUpdate()->get();

            foreach ($entries as $entry) {
                if (! TimesheetEntry::whereKey($entry->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id])) {
                    throw ValidationException::withMessages(['cutoff_date' => 'An entry was billed by another request. Preview the cutoff again.']);
                }
                $invoice->items()->create([
                    'kind' => 'time', 'job_task_id' => $entry->job_task_id, 'minutes' => (int) round((float) $entry->hours * 60),
                    'unit_cents' => $this->cents($entry->is_billable ? (string) BigDecimal::of($entry->billable_rate)->multipliedBy($entry->multiply_billable ? $entry->multiplier : '1')->toScale(2, RoundingMode::HalfUp) : '0'),
                    'note' => $entry->notes,
                    'timesheet_entry_id' => $entry->id,
                    'description' => $this->timeDescription($entry, $organisation->setting('timesheet_notes')),
                    'amount_cents' => $this->cents($entry->chargeOut()), 'gst_rate' => $data['gst_rate'],
                ]);
            }

            foreach ($costs as $expense) {
                if (! JobExpense::whereKey($expense->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id])) {
                    throw ValidationException::withMessages(['cutoff_date' => 'An expense was billed by another request. Preview the cutoff again.']);
                }
                $invoice->items()->create([
                    'kind' => 'cost', 'quantity' => '1', 'unit_cents' => $this->cents($expense->billable_amount),
                    'job_expense_id' => $expense->id,
                    'description' => $expense->description.' · '.$expense->expense_date->toDateString(),
                    'amount_cents' => $this->cents($expense->billable_amount), 'gst_rate' => $data['gst_rate'],
                ]);
            }

            if ($entries->isEmpty() && $costs->isEmpty()) {
                throw ValidationException::withMessages(['cutoff_date' => 'No approved, unbilled time or expenses through that cutoff.']);
            }

            return $invoice;
        }, 3);
    }

    /** Issue the organisation's next invoice number, skipping any already in use, and advance the sequence. */
    private function nextReference(Organisation $organisation, string $invoiceDate): string
    {
        $next = (int) ($organisation->setting('invoice_next') ?? ((int) Invoice::max('number') + 1));
        do {
            $reference = SettingsController::format($organisation->setting('invoice_prefix'), (int) $organisation->setting('invoice_pad'), $next++, $invoiceDate);
        } while (Invoice::where('reference', $reference)->exists());
        $organisation->settings = array_replace($organisation->settings ?? [], ['invoice_next' => $next]);
        $organisation->save();

        return $reference;
    }

    private function timeDescription(TimesheetEntry $entry, string $notes): string
    {
        $task = $entry->assignment->task->name.($entry->assignment->label ? ' · '.$entry->assignment->label : '');
        $note = trim((string) $entry->notes);

        return match (true) {
            $notes === 'task' && $note !== '' => $task.' – '.$note,
            $notes === 'detail' => implode(' · ', array_filter([$task, $entry->entry_date->format('j M Y'), $entry->hours.' h', $entry->week?->user?->name]))
                .($note !== '' ? ' – '.$note : ''),
            default => $task.' · '.$entry->entry_date->toDateString().' · '.$entry->hours.' h',
        };
    }

    private function cents(string|int|float $amount): int
    {
        return BigDecimal::of($amount)->multipliedBy(100)->toInt();
    }
}
