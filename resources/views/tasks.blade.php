@extends('layout')
@section('title', 'Task catalogue')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Settings</h1><p>The task catalogue: reusable work and default charge-out rates available to jobs.</p></div></div>
@include('partials.settings-tabs')
<div class="detail-grid">
    <section class="panel padded" aria-labelledby="catalogue-heading">
        <h2 id="catalogue-heading">Catalogue tasks</h2>
        @forelse($tasks as $task)
            <details class="task-entry" @if((string) old('form_task') === (string) $task->id) open @endif>
                <summary><strong>{{ $task->name }}</strong><span class="badge {{ $task->is_active ? 'green' : 'neutral' }}">{{ $task->is_active ? 'Active' : 'Archived' }}</span></summary>
                @include('partials.catalogue-task-form', ['task' => $task])
            </details>
        @empty
            <p>No catalogue tasks yet.</p>
        @endforelse
        {{ $tasks->links('pagination') }}
    </section>
    <section class="panel padded" aria-labelledby="new-task-heading">
        <h2 id="new-task-heading">New catalogue task</h2>
        @include('partials.catalogue-task-form', ['task' => null])
    </section>
</div>
@endsection
