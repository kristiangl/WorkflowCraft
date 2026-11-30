<?php

namespace App\Services\Jobs;

use App\Models\Organisation;
use App\Models\WorkJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** All time recorded against a job: WorkflowCraft timesheet entries and imported WorkflowMax time, as one list. */
class JobTime
{
    public const COLUMNS = ['date' => 'Date', 'staff' => 'Staff', 'task' => 'Task', 'time' => 'Time', 'billable' => 'Billable',
        'status' => 'Status', 'invoice' => 'Invoice', 'note' => 'Note'];

    private const SORTS = ['date' => 'entry_date', 'staff' => 'staff', 'task' => 'task', 'time' => 'minutes'];

    public function query(WorkJob $job, array $filters): Builder
    {
        $organisation = Organisation::currentId();
        $timesheets = DB::table('timesheet_entries as e')
            ->join('timesheet_weeks as w', 'w.id', '=', 'e.timesheet_week_id')
            ->join('job_tasks as jt', 'jt.id', '=', 'e.job_task_id')
            ->join('tasks as t', 't.id', '=', 'jt.task_id')
            ->join('users as u', 'u.id', '=', 'w.user_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'e.invoice_id')
            ->where('jt.work_job_id', $job->id)->where('w.organisation_id', $organisation)
            ->selectRaw("'timesheet' as source, e.id, e.entry_date, w.user_id, u.name as staff, e.job_task_id, t.name as task, jt.label,
                ROUND(e.hours * 60) as minutes, e.is_billable, e.notes, w.status, i.id as invoice_id, i.reference as invoice_reference,
                i.number as invoice_number, e.billable_rate, e.multiplier, e.multiply_billable");
        $imported = DB::table('historical_time_entries as h')
            ->join('job_tasks as jt', 'jt.id', '=', 'h.job_task_id')
            ->join('tasks as t', 't.id', '=', 'jt.task_id')
            ->join('users as u', 'u.id', '=', 'h.user_id')
            ->where('jt.work_job_id', $job->id)->where('h.organisation_id', $organisation)
            ->selectRaw("'imported' as source, h.id, h.entry_date, h.user_id, u.name as staff, h.job_task_id, t.name as task, jt.label,
                h.minutes, h.is_billable, h.notes, 'imported' as status, NULL as invoice_id, NULL as invoice_reference, NULL as invoice_number,
                NULL as billable_rate, NULL as multiplier, NULL as multiply_billable");

        $query = DB::query()->fromSub($timesheets->unionAll($imported), 'time');
        $query->when($filters['from'] ?? null, fn ($q, $from) => $q->where('entry_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('entry_date', '<=', $to))
            ->when($filters['task'] ?? null, fn ($q, $task) => $q->where('job_task_id', $task))
            ->when($filters['staff'] ?? null, fn ($q, $staff) => $q->where('user_id', $staff))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when(isset($filters['billable']) && $filters['billable'] !== '', fn ($q) => $q->where('is_billable', (bool) $filters['billable']))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('notes', 'like', '%'.$search.'%'));

        return $query;
    }

    public function sorted(Builder $query, ?string $sort, ?string $direction): Builder
    {
        $column = self::SORTS[$sort ?? 'date'] ?? 'entry_date';
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $direction)->orderBy('entry_date', 'desc')->orderBy('id', 'desc');
    }

    public static function clock(int $minutes): string
    {
        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
