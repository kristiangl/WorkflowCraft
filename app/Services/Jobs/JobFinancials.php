<?php

namespace App\Services\Jobs;

use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\OrganisationMembership;
use App\Models\Organisation;
use App\Models\TimesheetEntry;
use App\Models\WorkJob;
use Illuminate\Support\Facades\DB;

/**
 * Estimates, actual time and cost, charge-out value, invoiced amounts and unbilled work for a job,
 * per task and for costs. Amounts are in cents and before GST.
 */
class JobFinancials
{
    public function build(WorkJob $job): array
    {
        $job->loadMissing('jobTasks.task');
        $taskIds = $job->jobTasks->pluck('id');

        $entries = TimesheetEntry::whereIn('job_task_id', $taskIds)->whereHas('week')->with('week')->get();
        $imported = HistoricalTimeEntry::whereIn('job_task_id', $taskIds)->get();
        $baseRates = OrganisationMembership::where('organisation_id', Organisation::currentId())->pluck('base_pay_rate', 'user_id');
        $invoiceIds = Invoice::where('work_job_id', $job->id)->where('status', '!=', 'void')->pluck('id');
        $invoicedLines = DB::table('invoice_items as ii')
            ->leftJoin('timesheet_entries as te', 'te.id', '=', 'ii.timesheet_entry_id')
            ->whereIn('ii.invoice_id', $invoiceIds)
            ->selectRaw('COALESCE(ii.job_task_id, te.job_task_id) as job_task_id, ii.job_expense_id, ii.kind, ii.amount_cents')
            ->get();

        $rows = [];
        foreach ($job->jobTasks as $assignment) {
            $rate = $assignment->billable() ? (float) $assignment->effectiveBillableRate() : 0.0;
            $mine = $entries->where('job_task_id', $assignment->id);
            $approved = $mine->filter(fn ($entry) => $entry->week->status === 'approved');
            $history = $imported->where('job_task_id', $assignment->id);
            $estimatedMinutes = $assignment->estimated_hours !== null ? (int) round((float) $assignment->estimated_hours * 60) : null;
            $historyMinutes = (int) $history->sum('minutes');
            $rows[] = [
                'name' => $assignment->task->name.($assignment->label ? ' · '.$assignment->label : ''),
                'complete' => $assignment->is_complete,
                'estimated_minutes' => $estimatedMinutes,
                'estimated_cents' => $estimatedMinutes !== null ? (int) round($estimatedMinutes / 60 * $rate * 100) : null,
                'actual_minutes' => (int) round($approved->sum(fn ($entry) => (float) $entry->hours * 60)) + $historyMinutes,
                'pending_minutes' => (int) round($mine->filter(fn ($entry) => $entry->week->status !== 'approved')->sum(fn ($entry) => (float) $entry->hours * 60)),
                'imported_minutes' => $historyMinutes,
                'cost_cents' => (int) round($approved->sum(fn ($entry) => (float) $entry->labourCost() * 100)
                    + $history->sum(fn ($entry) => $entry->minutes / 60 * (float) ($baseRates[$entry->user_id] ?? 0) * 100)),
                'charge_cents' => (int) round($approved->sum(fn ($entry) => (float) $entry->chargeOut() * 100)
                    + $history->where('is_billable', true)->sum(fn ($entry) => $entry->minutes / 60 * $rate * 100)),
                'invoiced_cents' => (int) $invoicedLines->where('job_task_id', $assignment->id)->sum('amount_cents'),
                'unbilled_cents' => (int) round($approved->filter(fn ($entry) => $entry->is_billable && $entry->invoice_id === null)
                    ->sum(fn ($entry) => (float) $entry->chargeOut() * 100)),
            ];
        }

        $expenses = JobExpense::where('work_job_id', $job->id)->get();
        $approvedCosts = $expenses->where('status', 'approved');
        $costs = [
            'cost_cents' => (int) round($approvedCosts->sum(fn ($expense) => (float) $expense->cost_amount * 100)),
            'charge_cents' => (int) round($approvedCosts->where('is_billable', true)->sum(fn ($expense) => (float) $expense->billable_amount * 100)),
            'invoiced_cents' => (int) $invoicedLines->filter(fn ($line) => $line->job_expense_id !== null || $line->kind === 'cost')->sum('amount_cents'),
            'unbilled_cents' => (int) round($approvedCosts->where('is_billable', true)->whereNull('invoice_id')->sum(fn ($expense) => (float) $expense->billable_amount * 100)),
            'pending_cents' => (int) round($expenses->where('status', 'submitted')->sum(fn ($expense) => (float) $expense->billable_amount * 100)),
            'count' => $expenses->count(),
        ];
        $otherInvoiced = (int) $invoicedLines->filter(fn ($line) => $line->job_task_id === null && $line->job_expense_id === null && $line->kind !== 'cost')->sum('amount_cents');

        $invoices = Invoice::where('work_job_id', $job->id)->with('items', 'payments')->get();
        $live = $invoices->where('status', '!=', 'void');
        $sum = fn (string $key) => array_sum(array_column($rows, $key));

        return [
            'tasks' => $rows,
            'costs' => $costs,
            'other_invoiced_cents' => $otherInvoiced,
            'totals' => [
                'estimated_minutes' => $sum('estimated_minutes'), 'estimated_cents' => $sum('estimated_cents'),
                'actual_minutes' => $sum('actual_minutes'), 'pending_minutes' => $sum('pending_minutes'),
                'cost_cents' => $sum('cost_cents') + $costs['cost_cents'], 'charge_cents' => $sum('charge_cents') + $costs['charge_cents'],
                'invoiced_cents' => $sum('invoiced_cents') + $costs['invoiced_cents'] + $otherInvoiced,
                'unbilled_cents' => $sum('unbilled_cents') + $costs['unbilled_cents'],
            ],
            'invoices' => [
                'count' => $live->count(),
                'total_cents' => (int) $live->sum(fn (Invoice $invoice) => $invoice->totals()['total']),
                'paid_cents' => (int) $live->sum(fn (Invoice $invoice) => $invoice->payments->sum('amount_cents')),
                'outstanding_cents' => (int) $live->whereIn('status', ['approved'])->sum(fn (Invoice $invoice) => $invoice->balanceCents()),
            ],
            'budget_cents' => $job->budget_amount !== null ? (int) round((float) $job->budget_amount * 100) : null,
        ];
    }
}
