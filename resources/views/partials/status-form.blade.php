<form action="{{ route('jobs.post-update', $job) }}" method="post" class="form-stack">
    @csrf
    <label>Status badge <select name="status_label"><option value="">No badge</option>@foreach($statuses as $label => $colour)<option @selected(old('status_label') === $label)>{{ $label }}</option>@endforeach</select></label>
    <label>Update <textarea name="note" rows="4" maxlength="2000" required placeholder="What has changed?">{{ old('note') }}</textarea></label>
    <div><button type="submit" class="button primary">Post update</button></div>
</form>
