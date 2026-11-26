@php($retain = (string) old('entry_form', 'none') === (string) ($entry?->id ?? 'new'))
<form class="form-stack" method="post" action="{{ $entry ? route('timesheets.update', $entry) : route('timesheets.store') }}">
    @csrf
    @if($entry) @method('PUT') @endif
    <input type="hidden" name="entry_form" value="{{ $entry?->id ?? 'new' }}">
    <label>Job task <select name="job_task_id" required>
        <option value="">Select a job task</option>
        @foreach($assignments as $assignment)
            <option value="{{ $assignment->id }}" @selected(($retain ? old('job_task_id') : $entry?->job_task_id) == $assignment->id) @disabled($entry?->job_task_id !== $assignment->id && ($assignment->is_complete || !in_array($assignment->job->state, ['active', 'on_hold'], true)))>
                {{ $assignment->job->job_number }} · {{ $assignment->task->name }}{{ $assignment->label ? ' · '.$assignment->label : '' }}
            </option>
        @endforeach
    </select></label>
    <div class="form-grid">
        <label>Date <input type="date" name="entry_date" min="{{ $start->toDateString() }}" max="{{ min($today, $start->addDays(6)->toDateString()) }}" value="{{ $retain ? old('entry_date') : ($entry?->entry_date->toDateString() ?? min($today, $start->addDays(6)->toDateString())) }}" required></label>
        <label>Hours <input type="number" name="hours" step="0.01" min="0.01" max="24" value="{{ $retain ? old('hours') : $entry?->hours }}" required></label>
    </div>
    <label>Pay multiplier <input type="number" name="multiplier" step="0.01" min="0.01" max="9.99" value="{{ $retain ? old('multiplier') : ($entry?->multiplier ?? '1.00') }}" required></label>
    <input type="hidden" name="multiply_billable" value="0">
    <label class="check"><input type="checkbox" name="multiply_billable" value="1" @checked($retain ? old('multiply_billable') : $entry?->multiply_billable)> Apply multiplier to charge-out too</label>
    <input type="hidden" name="is_ordinary" value="0">
    <label class="check"><input type="checkbox" name="is_ordinary" value="1" @checked($retain ? old('is_ordinary') : ($entry?->is_ordinary ?? true))> Ordinary hours for leave accrual</label>
    <label>Notes <textarea name="notes" maxlength="2000" rows="2">{{ $retain ? old('notes') : $entry?->notes }}</textarea></label>
    <div><button class="button {{ $entry ? 'subdued' : 'primary' }}">{{ $entry ? 'Save changes' : 'Add entry' }}</button></div>
</form>
