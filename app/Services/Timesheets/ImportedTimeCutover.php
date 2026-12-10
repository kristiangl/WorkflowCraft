<?php

namespace App\Services\Timesheets;

use App\Models\HistoricalTimeEntry;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\PayrollPeriod;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Services\Payroll;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Imported WorkflowMax time from the organisation's switch-over date onwards is ordinary work that still has to be
 * reviewed, paid and billed here, so it moves onto people's timesheets as normal entries. Earlier time stays as
 * read-only history, because WorkflowMax already paid and invoiced it.
 */
class ImportedTimeCutover
{
    /** WorkflowMax time IDs already in this organisation, as history or moved onto a timesheet. */
    public static function knownSources(): Collection
    {
        return HistoricalTimeEntry::pluck('source_id')
            ->merge(TimesheetEntry::whereNotNull('import_source')->whereHas('week')->pluck('import_source'))
            ->flip();
    }

    /** @return array{moved: int, kept: int} */
    public function apply(): array
    {
        $cutover = Organisation::option('time_cutover');
        if (! $cutover) {
            return ['moved' => 0, 'kept' => 0];
        }

        return DB::transaction(function () use ($cutover) {
            Payroll::lockOrganisation();
            $lockedTo = Organisation::option('wip_lock_date');
            $payroll = PayrollPeriod::whereNotNull('locked_at')->get(['start_date', 'end_date']);
            $rates = OrganisationMembership::where('organisation_id', Organisation::currentId())->pluck('base_pay_rate', 'user_id');
            $result = ['moved' => 0, 'kept' => 0];

            $entries = HistoricalTimeEntry::whereDate('entry_date', '>=', $cutover)->whereHas('assignment.job')
                ->with('assignment.job', 'assignment.task')->orderBy('user_id')->orderBy('entry_date')->orderBy('id')->get();
            foreach ($entries as $imported) {
                $date = $imported->entry_date->toDateString();
                $inLockedPayroll = $payroll->contains(fn ($period) => substr((string) $period->start_date, 0, 10) <= $date && substr((string) $period->end_date, 0, 10) >= $date);
                if (($lockedTo && $date <= $lockedTo) || $inLockedPayroll || ! $rates->has($imported->user_id)) {
                    $result['kept']++;

                    continue;
                }

                $period = TimesheetPeriod::for($imported->user_id, $date);
                $sheet = $period->sheet
                    ? TimesheetWeek::whereKey($period->sheet->id)->lockForUpdate()->firstOrFail()
                    : TimesheetWeek::firstOrCreate(['user_id' => $imported->user_id, 'week_start' => $period->start->toDateString(), 'organisation_id' => Organisation::currentId()], ['days' => $period->days]);
                if (! $sheet->isEditable()) {
                    $result['kept']++;

                    continue;
                }

                $sheet->entries()->create([
                    'job_task_id' => $imported->job_task_id,
                    'entry_date' => $date,
                    'hours' => number_format(round($imported->minutes / 60, 2), 2, '.', ''),
                    'notes' => $imported->notes === null ? null : mb_substr($imported->notes, 0, 2000),
                    'is_billable' => $imported->is_billable,
                    'pay_rate' => $rates[$imported->user_id],
                    'billable_rate' => $imported->assignment->effectiveBillableRate(),
                    'multiplier' => '1.00',
                    'multiply_billable' => false,
                    'is_ordinary' => true,
                    'import_source' => $imported->source_id,
                ]);
                $imported->delete();
                $result['moved']++;
            }

            return $result;
        }, 3);
    }
}
