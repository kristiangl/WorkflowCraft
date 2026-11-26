@extends('layout')
@section('title', 'Imported time')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>Imported time</h1><p>Historical WorkflowMax entries for your account.</p></div>
    <a class="button subdued" href="{{ route('timesheets.index') }}">← Weekly timesheet</a>
</div>
<section class="panel" aria-label="Imported time entries">
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Date</th><th scope="col">Job and task</th><th scope="col">Duration</th><th scope="col">Billable</th><th scope="col">Notes</th></tr></thead>
            <tbody>
            @forelse($entries as $entry)
                <tr><td>{{ $entry->entry_date->format('j M Y') }}</td><td>{{ $entry->assignment->job->job_number }} · {{ $entry->assignment->task->name }}</td>
                    <td>{{ intdiv($entry->minutes, 60) }} h {{ $entry->minutes % 60 }} m</td><td>{{ $entry->is_billable ? 'Yes' : 'No' }}</td><td>{{ $entry->notes }}</td></tr>
            @empty
                <tr><td colspan="5"><div class="empty">No historical entries.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links('pagination') }}
</section>
@endsection
