@php($retain = (string) old('entry_form', 'none') === (string) ($entry?->id ?? 'new'))
@php($selectedTask = $retain ? old('job_task_id') : $entry?->job_task_id)
@php($future = (bool) \App\Models\Organisation::option('future_time'))
@php($timeMax = $future ? '' : $today)
@php($selectedJob = $retain ? old('job_id') : ($entry?->assignment?->work_job_id ?? (! $future && $start->toDateString() > $today ? 'leave' : '')))
@php($open = fn ($assignment) => ! $assignment->is_complete && in_array($assignment->job->state, ['active', 'on_hold'], true))
<form class="form-stack" method="post" action="{{ $entry ? route('timesheets.update', $entry) : route('timesheets.store') }}" data-entry-form
    data-time-max="{{ $timeMax }}">
    <input type="hidden" name="viewing" value="{{ $start->toDateString() }}">
    @csrf
    @if($entry) @method('PUT') @endif
    <input type="hidden" name="entry_form" value="{{ $entry?->id ?? 'new' }}">
    @unless($entry)
        <input type="hidden" name="calendar_event" value="{{ $retain ? old('calendar_event') : '' }}">
        <p class="notice calendar-preview" data-calendar-preview hidden>Preview from your calendar: <strong data-calendar-title></strong> <button type="button" class="text-link" data-calendar-clear>Clear</button></p>
    @endunless
    <div class="form-grid">
        <label>Job <select name="job_id" data-job data-searchable required>
            <option value="">Type a job number or name</option>
            @unless($entry)<option value="leave" @selected($selectedJob === 'leave')>Leave</option>@endunless
            @foreach($assignments->groupBy('work_job_id') as $jobId => $tasks)
                @php($job = $tasks->first()->job)
                <option value="{{ $jobId }}" @selected((string) $selectedJob === (string) $jobId) @disabled(! $tasks->contains($open) && ! $tasks->contains('id', $entry?->job_task_id))>{{ $job->job_number }} · {{ $job->name }}</option>
            @endforeach
        </select></label>
        <label data-time-only>Task <select name="job_task_id" data-task required>
            <option value="">Select a task</option>
            @foreach($assignments->groupBy('work_job_id') as $jobId => $tasks)
                <optgroup label="{{ $tasks->first()->job->job_number }}" data-job="{{ $jobId }}">
                    @foreach($tasks as $assignment)
                        <option value="{{ $assignment->id }}" @selected((string) $selectedTask === (string) $assignment->id) @disabled($entry?->job_task_id !== $assignment->id && ! $open($assignment))>{{ $assignment->task->name }}{{ $assignment->label ? ' · '.$assignment->label : '' }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select></label>
        @unless($entry)
            <label data-leave-only hidden>Leave type <select name="leave_type" disabled>
                @foreach(\App\Models\LeaveRequest::TYPES as $type => $label)<option value="{{ $type }}" @selected(($retain ? old('leave_type') : null) === $type)>{{ $label }}</option>@endforeach
            </select></label>
        @endunless
    </div>
    <div class="form-grid">
        <label>Date <input type="date" name="entry_date" @if($timeMax) max="{{ $timeMax }}" @endif value="{{ $retain ? old('entry_date') : ($entry?->entry_date->toDateString() ?? max($start->toDateString(), min($today, $period->end()->toDateString()))) }}" required></label>
        <label>Hours <input type="number" name="hours" step="0.01" min="0.01" max="24" value="{{ $retain ? old('hours') : $entry?->hours }}" required></label>
    </div>
    <label data-time-only>Notes <textarea name="notes" maxlength="2000" rows="2" placeholder="Mention overtime or penalty rates here for your reviewer">{{ $retain ? old('notes') : $entry?->notes }}</textarea></label>
    <div><button class="button {{ $entry ? 'subdued' : 'primary' }}" data-submit>{{ $entry ? 'Save changes' : 'Add entry' }}</button></div>
</form>
