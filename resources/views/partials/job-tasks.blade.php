@php($canManage = auth()->user()->canManageJobs())
<section class="panel padded job-tasks" id="tasks">
    <div class="task-heading">
        <h2>Job tasks</h2>
        @if($canManage)<a class="text-link" href="{{ route('tasks.index') }}">Task catalogue →</a>@endif
    </div>
    @forelse($job->jobTasks as $jobTask)
        <details class="task-entry" @if((string) old('form_assignment') === (string) $jobTask->id) open @endif>
            <summary>
                <strong>{{ $jobTask->task->name }}@if($jobTask->label) · {{ $jobTask->label }}@endif</strong>
                <span class="badge {{ $jobTask->is_complete ? 'green' : 'neutral' }}">{{ $jobTask->is_complete ? 'Complete' : 'Open' }}</span>
            </summary>
            <dl class="task-facts">
                <div><dt>Estimated hours</dt><dd>{{ $jobTask->estimated_hours ?? '—' }}</dd></div>
                @if($canManage)
                    <div><dt>Charge-out rate</dt><dd>{{ $jobTask->billable() ? '$'.number_format($jobTask->effectiveBillableRate(), 2).' / hr' : 'Non-billable' }}</dd></div>
                    <div><dt>Rate source</dt><dd>{{ ! $jobTask->billable() ? 'Non-billable task' : ($jobTask->override_billable_rate === null ? 'Catalogue default' : 'Job override') }}</dd></div>
                @endif
            </dl>
            @if($canManage)
                <form class="form-stack" method="post" action="{{ route('jobs.tasks.update', [$job, $jobTask]) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="form_assignment" value="{{ $jobTask->id }}">
                    @include('partials.job-task-fields', ['assignment' => $jobTask])
                    <input type="hidden" name="is_complete" value="0">
                    <label class="check"><input name="is_complete" type="checkbox" value="1" @checked((string) old('form_assignment') === (string) $jobTask->id ? old('is_complete') : $jobTask->is_complete)> Complete</label>
                    <input type="hidden" name="is_billable" value="0">
                    <label class="check"><input name="is_billable" type="checkbox" value="1" @checked((string) old('form_assignment') === (string) $jobTask->id ? old('is_billable') : $jobTask->is_billable)> Billable assignment</label>
                    <div><button class="button subdued">Save assignment</button></div>
                </form>
            @endif
        </details>
    @empty
        <p>No tasks assigned to this job.</p>
    @endforelse
    @if($canManage && $catalogue->isNotEmpty())
        <details class="task-entry" @if(old('form_assignment') === 'new') open @endif>
            <summary><strong>+ Add a task</strong></summary>
            <form class="form-stack" method="post" action="{{ route('jobs.tasks.store', $job) }}">
                @csrf
                <input type="hidden" name="form_assignment" value="new">
                <label>Catalogue task
                    <select name="task_id" required>
                        <option value="">Select a task</option>
                        @foreach($catalogue as $task)<option value="{{ $task->id }}" @selected(old('task_id') == $task->id)>{{ $task->name }}</option>@endforeach
                    </select>
                </label>
                @include('partials.job-task-fields', ['assignment' => null])
                <div><button class="button primary">Add to job</button></div>
            </form>
        </details>
    @elseif($canManage)
        <p class="task-entry">Create or activate a catalogue task to assign it here.</p>
    @endif
</section>
