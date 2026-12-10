<?php

namespace App\Http\Controllers;

use App\Models\HistoricalTimeEntry;
use App\Models\JobTask;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\PayrollPeriod;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Services\Calendar\CalendarEvents;
use App\Services\Calendar\EventMatcher;
use App\Services\Payroll;
use App\Services\Timesheets\TimesheetPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TimesheetController extends Controller
{
    public function index(Request $request)
    {
        $this->active($request);
        $data = $request->validate(['week' => 'nullable|date_format:Y-m-d']);
        $period = TimesheetPeriod::for($request->user()->id, $data['week'] ?? $this->today());

        return $this->page($period->sheet ? TimesheetWeek::find($period->sheet->id) : null, $period);
    }

    public function queue(Request $request)
    {
        $this->manager($request);
        $data = $request->validate(['status' => 'nullable|in:submitted,approved,returned']);
        $status = $data['status'] ?? 'submitted';
        $sheets = TimesheetWeek::where('status', $status)->with('user')->withSum('entries', 'hours')
            ->orderByDesc('week_start')->orderBy('id')->paginate(20)->withQueryString();

        return view('timesheets.queue', compact('sheets', 'status'));
    }

    public function review(Request $request, TimesheetWeek $sheet)
    {
        $this->manager($request);

        return $this->page($sheet, TimesheetPeriod::ofSheet($sheet), true)
            ->with('canDecide', $sheet->user_id !== $request->user()->id || $request->user()->maySelfReview());
    }

    public function save(Request $request, ?TimesheetEntry $entry = null)
    {
        $this->active($request);
        if (! $entry && $request->input('job_id') === 'leave') {
            $leave = PayrollController::submitLeave($request->user(), $request->validate([
                'entry_date' => 'required|date_format:Y-m-d',
                'leave_type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
                'hours' => 'required|numeric|decimal:0,2|between:0.01,24',
            ]));

            return redirect()->route('timesheets.index', ['week' => TimesheetPeriod::for($request->user()->id, substr((string) $leave->leave_date, 0, 10))->start->toDateString()])->with('notice', 'Leave requested.');
        }
        $data = $request->validate([
            'job_task_id' => ['required', 'integer', Rule::exists('job_tasks', 'id')],
            'entry_date' => ['required', 'date_format:Y-m-d', ...(Organisation::option('future_time') ? [] : ['before_or_equal:'.$this->today()])],
            'hours' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,24'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'calendar_event' => ['nullable', 'string', 'size:40', 'alpha_num'],
        ]);
        $viewing = $request->validate(['viewing' => 'nullable|date_format:Y-m-d'])['viewing'] ?? null;
        if ($entry) {
            unset($data['calendar_event']);
        }
        // Pay multipliers and leave-accrual flags affect gross pay, so only a reviewer sets them (see adjust()).
        if ($rounding = (int) Organisation::option('time_rounding')) {
            // Round up to the organisation's time unit, e.g. 6 minutes.
            $data['hours'] = number_format(min(24, ceil(round((float) $data['hours'] * 60, 4) / $rounding) * $rounding / 60), 2, '.', '');
        }
        Organisation::assertUnlocked('wip_lock_date', $data['entry_date'], 'entry_date', 'Time entries dated');
        $user = $request->user();

        DB::transaction(function () use ($user, $data, $entry) {
            Payroll::lockOrganisation();
            PayrollPeriod::checkDate($data['entry_date']);
            if ($entry) {
                $current = $this->editable($entry->timesheet_week_id, $user->id);
                $entry = $current->entries()->findOrFail($entry->id);
                PayrollPeriod::checkDate($entry->entry_date->toDateString());
                Organisation::assertUnlocked('wip_lock_date', $entry->entry_date->toDateString(), 'entry_date', 'Time entries dated');
            }
            // Time goes on the timesheet that covers its date, whichever one is open on screen.
            $period = TimesheetPeriod::for($user->id, $data['entry_date']);
            $sheet = $period->sheet
                ? TimesheetWeek::whereKey($period->sheet->id)->lockForUpdate()->firstOrFail()
                : TimesheetWeek::firstOrCreate(['user_id' => $user->id, 'week_start' => $period->start->toDateString(), 'organisation_id' => Organisation::currentId()], ['days' => $period->days]);
            if (! $sheet->isEditable()) {
                throw ValidationException::withMessages(['entry_date' => 'The timesheet for '.$period->start->format('j M').' – '.$period->end()->format('j M Y').' has been '.$sheet->status.', so it can’t be changed. Choose another date, or ask a reviewer to reopen it.']);
            }

            if (! empty($data['calendar_event']) && TimesheetEntry::where('calendar_event', $data['calendar_event'])
                ->whereHas('week', fn ($week) => $week->where('user_id', $user->id))->exists()) {
                throw ValidationException::withMessages(['calendar_event' => 'That calendar event is already on your timesheet.']);
            }

            $assignment = JobTask::whereHas('job')->whereHas('task')->with(['task', 'job'])->findOrFail($data['job_task_id']);
            $changed = ! $entry || $entry->job_task_id !== $assignment->id;
            if ($changed && ($assignment->is_complete || ! in_array($assignment->job->state, ['active', 'on_hold'], true))) {
                throw ValidationException::withMessages(['job_task_id' => 'Choose an open assignment on an active or on-hold job.']);
            }

            $used = $sheet->entries()->where('entry_date', $data['entry_date'])
                ->when($entry, fn ($query) => $query->whereKeyNot($entry->id))->sum('hours');
            $imported = HistoricalTimeEntry::where('user_id', $sheet->user_id)->whereDate('entry_date', $data['entry_date'])->sum('minutes');
            if (round((float) $used * 100) + round($imported / 60 * 100) + round((float) $data['hours'] * 100) > 2400) {
                throw ValidationException::withMessages(['hours' => 'Total time for one day cannot exceed 24 hours.']);
            }

            if ($changed) {
                $data += [
                    'pay_rate' => $user->memberships()->accepted()->where('organisation_id', Organisation::currentId())->sole()->base_pay_rate,
                    'billable_rate' => $assignment->effectiveBillableRate(),
                    'is_billable' => $assignment->billable(),
                ];
            }

            if ($entry) {
                $entry->fill($data)->forceFill(['timesheet_week_id' => $sheet->id])->save();
            } else {
                $sheet->entries()->create($data + ['multiplier' => '1.00', 'multiply_billable' => false, 'is_ordinary' => true]);
            }
        }, 3);

        // Stay on the timesheet that was open, and say where the time went if it was another one.
        $shown = $viewing ? TimesheetPeriod::for($user->id, $viewing) : null;
        if ($shown && ! $shown->contains($data['entry_date'])) {
            return redirect()->route('timesheets.index', ['week' => $shown->start->toDateString()])
                ->with('notice', 'Time saved for '.CarbonImmutable::parse($data['entry_date'])->format('D j M Y').'.');
        }

        return redirect()->route('timesheets.index', ['week' => TimesheetPeriod::for($user->id, $data['entry_date'])->start->toDateString()])->with('notice', 'Time saved.');
    }

    public function delete(Request $request, TimesheetEntry $entry)
    {
        $this->active($request);
        $start = DB::transaction(function () use ($request, $entry) {
            Payroll::lockOrganisation();
            PayrollPeriod::checkDate($entry->entry_date->toDateString());
            Organisation::assertUnlocked('wip_lock_date', $entry->entry_date->toDateString(), 'entry_date', 'Time entries dated');
            $sheet = $this->editable($entry->timesheet_week_id, $request->user()->id);
            $sheet->entries()->findOrFail($entry->id)->delete();

            return $sheet->week_start->toDateString();
        }, 3);

        return redirect()->route('timesheets.index', ['week' => $start])->with('notice', 'Entry removed.');
    }

    public function submit(Request $request, TimesheetWeek $sheet)
    {
        $this->active($request);
        DB::transaction(function () use ($request, $sheet) {
            Payroll::lockOrganisation();
            $locked = $this->editable($sheet->id, $request->user()->id);
            if (! $locked->entries()->exists()) {
                throw ValidationException::withMessages(['week' => 'Add an entry before submitting this timesheet.']);
            }
            $locked->update(['status' => 'submitted', 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null]);
        }, 3);

        return redirect()->route('timesheets.index', ['week' => $sheet->week_start->toDateString()])->with('notice', 'Timesheet submitted for review.');
    }

    public function adjust(Request $request, TimesheetWeek $sheet, TimesheetEntry $entry)
    {
        $this->manager($request);
        $this->notOwnWeek($request, $sheet);
        $data = $request->validate([
            'multiplier' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,9.99'],
            'multiply_billable' => ['required', 'boolean'],
            'is_ordinary' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($sheet, $entry, $data) {
            Payroll::lockOrganisation();
            $locked = TimesheetWeek::whereKey($sheet->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'submitted', 409, 'Adjust pay settings while the week is awaiting review.');
            $entry = $locked->entries()->findOrFail($entry->id);
            PayrollPeriod::checkDate($entry->entry_date->toDateString());
            $entry->update($data);
        }, 3);

        return redirect()->route('timesheets.review', $sheet)->with('notice', 'Pay settings saved.');
    }

    public function decide(Request $request, TimesheetWeek $sheet)
    {
        $this->manager($request);
        $this->notOwnWeek($request, $sheet);
        $data = $request->validate([
            'decision' => 'required|in:approved,returned,reopened',
            'review_note' => 'required_unless:decision,approved|nullable|string|max:2000',
        ]);
        $changed = DB::transaction(function () use ($sheet, $data, $request) {
            Payroll::lockOrganisation();
            $from = $data['decision'] === 'reopened' ? 'approved' : 'submitted';
            if ($from === 'approved') {
                $locked = TimesheetWeek::whereKey($sheet->id)->lockForUpdate()->firstOrFail();
                if ($locked->entries()->whereNotNull('invoice_id')->exists()) {
                    throw ValidationException::withMessages(['decision' => 'Void the invoice that bills this week before reopening it.']);
                }
                foreach ($locked->entries()->pluck('entry_date') as $date) {
                    PayrollPeriod::checkDate($date->toDateString(), 'decision');
                }
            }

            return TimesheetWeek::whereKey($sheet->id)->where('status', $from)->update([
                'status' => $data['decision'] === 'approved' ? 'approved' : 'returned',
                'review_note' => $data['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }, 3);
        abort_unless($changed, 409, 'This week has already been reviewed.');

        return redirect()->route('timesheets.queue')->with('notice', match ($data['decision']) {
            'approved' => 'Week approved.', 'returned' => 'Week returned.', 'reopened' => 'Week reopened for changes.',
        });
    }

    private function page(?TimesheetWeek $sheet, TimesheetPeriod $period, bool $review = false)
    {
        $start = $period->start;
        $entries = $sheet?->entries()->with(['assignment.job', 'assignment.task'])->orderBy('entry_date')->orderBy('id')->get() ?? collect();
        $editable = ! $review && (! $sheet || $sheet->isEditable());
        $assignments = $editable ? JobTask::whereHas('job')->whereHas('task')->where(function ($query) use ($entries) {
            $query->where(fn ($open) => $open->where('is_complete', false)
                ->whereHas('job', fn ($job) => $job->whereIn('state', ['active', 'on_hold'])))
                ->orWhereIn('id', $entries->pluck('job_task_id'));
        })->with(['job', 'task'])->get()->sortBy(fn ($assignment) => $assignment->job->job_number.' '.$assignment->task->name) : collect();

        $calendar = $editable && auth()->user()->calendar_url ? $this->calendar($period, $assignments) : null;

        $owner = $sheet?->user_id ?? auth()->id();
        $week = [$start->toDateString(), $period->end()->toDateString()];
        $leave = LeaveRequest::where('user_id', $owner)->whereBetween('leave_date', $week)->orderBy('leave_date')->get();
        // Time brought in from WorkflowMax is part of the person's record, so it shows with their other time, read-only.
        $imported = HistoricalTimeEntry::where('user_id', $owner)->whereBetween('entry_date', $week)
            ->with(['assignment.job', 'assignment.task'])->orderBy('entry_date')->orderBy('id')->get();

        return view('timesheets.week', compact('sheet', 'start', 'period', 'entries', 'imported', 'editable', 'review', 'assignments', 'leave', 'calendar') + ['today' => $this->today()]);
    }

    /** The person's calendar events this week, each with a suggested job, task and notes, and whether it was added already. */
    private function calendar(TimesheetPeriod $period, $assignments): array
    {
        $result = ['events' => [], 'error' => null];
        for ($monday = $period->start; $monday->lte($period->end()); $monday = $monday->addWeek()) {
            $week = app(CalendarEvents::class)->week(auth()->user(), $monday, request()->boolean('refresh_calendar'));
            $result = ['events' => [...$result['events'], ...$week['events']], 'error' => $result['error'] ?? $week['error']];
        }
        $open = $assignments->filter(fn (JobTask $assignment) => ! $assignment->is_complete && in_array($assignment->job->state, ['active', 'on_hold'], true));
        $matcher = new EventMatcher($open, request()->attributes->get('organisation_membership')?->default_task_id);
        $added = TimesheetEntry::whereIn('calendar_event', array_column($result['events'], 'key'))
            ->whereHas('week', fn ($week) => $week->where('user_id', auth()->id()))->pluck('calendar_event')->flip();
        $today = $this->today();
        $future = (bool) Organisation::option('future_time');

        return ['error' => $result['error'], 'events' => array_map(fn (array $event) => $event + [
            'suggestion' => $matcher->suggest($event), 'added' => isset($added[$event['key']]), 'future' => ! $future && $event['date'] > $today,
        ], $result['events'])];
    }

    private function editable(int $id, int $userId): TimesheetWeek
    {
        $sheet = TimesheetWeek::whereKey($id)->where('user_id', $userId)->lockForUpdate()->firstOrFail();
        abort_unless($sheet->isEditable(), 409, 'This week is locked.');

        return $sheet;
    }

    private function today(): string
    {
        return now(Organisation::timezone())->toDateString();
    }

    private function active(Request $request): void
    {
        abort_unless($request->user()->is_active, 403);
    }

    private function manager(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }

    private function notOwnWeek(Request $request, TimesheetWeek $sheet): void
    {
        abort_if($sheet->user_id === $request->user()->id && ! $request->user()->maySelfReview(), 403,
            'Another manager or administrator needs to review your own timesheet.');
    }
}
