@php($retain = (string) old('form_task', 'none') === (string) ($task?->id ?? 'new'))
<form action="{{ $task ? route('tasks.update', $task) : route('tasks.store') }}" method="post" class="form-stack">
    @csrf
    @if($task) @method('PUT') @endif
    <input type="hidden" name="form_task" value="{{ $task?->id ?? 'new' }}">
    <label>Task name <input name="name" maxlength="255" required value="{{ $retain ? old('name') : $task?->name }}"></label>
    <label>Default charge-out rate (AUD/hr) <input name="default_billable_rate" type="number" step="0.01" min="0" max="99999999.99" required value="{{ $retain ? old('default_billable_rate') : ($task?->default_billable_rate ?? '0.00') }}"></label>
    <input type="hidden" name="is_billable" value="0">
    <label class="check"><input type="checkbox" name="is_billable" value="1" @checked($retain ? old('is_billable') : ($task?->is_billable ?? true))> Billable</label>
    <input type="hidden" name="is_active" value="0">
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($retain ? old('is_active') : ($task?->is_active ?? true))> Available for new assignments</label>
    <div><button class="button primary">{{ $task ? 'Save task' : 'Create task' }}</button></div>
</form>
