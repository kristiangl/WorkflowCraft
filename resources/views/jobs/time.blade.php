@extends('layout')
@section('title', $job->job_number.' time')
@section('mode', 'app-shell')
@section('content')
@include('jobs.header')
@php($sortLink = fn ($column) => route('jobs.time', [$job] + array_filter($filters + ['sort' => $column, 'direction' => ($filters['sort'] ?? 'date') === $column && ($filters['direction'] ?? 'desc') === 'desc' ? 'asc' : 'desc'], fn ($value) => $value !== null && $value !== '')))
<section class="panel padded">
    <form method="get" class="filter-bar">
        <label>From <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label>To <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <label>Task <select name="task"><option value="">All tasks</option>@foreach($job->jobTasks as $assignment)<option value="{{ $assignment->id }}" @selected(($filters['task'] ?? '') == $assignment->id)>{{ $assignment->task->name }}{{ $assignment->label ? ' · '.$assignment->label : '' }}</option>@endforeach</select></label>
        <label>Staff <select name="staff"><option value="">All staff</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected(($filters['staff'] ?? '') == $person->id)>{{ $person->name }}</option>@endforeach</select></label>
        <label>Source <select name="source"><option value="">All time</option><option value="timesheet" @selected(($filters['source'] ?? '') === 'timesheet')>Timesheets</option><option value="imported" @selected(($filters['source'] ?? '') === 'imported')>Imported</option></select></label>
        <label>Billable <select name="billable"><option value="">Any</option><option value="1" @selected(($filters['billable'] ?? '') === '1')>Billable</option><option value="0" @selected(($filters['billable'] ?? '') === '0')>Non-billable</option></select></label>
        <label>Note contains <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100"></label>
        <div class="actions"><button class="button primary">Filter</button><a class="button subdued" href="{{ route('jobs.time', $job) }}">Clear</a></div>
    </form>
</section>
<section class="panel details" aria-label="Time totals">
    <dl>
        <div><dt>Entries</dt><dd>{{ number_format($totals->entries) }}</dd></div>
        <div><dt>Total time</dt><dd>{{ \App\Models\Organisation::formatMinutes((int) $totals->minutes) }} h</dd></div>
        <div><dt>Billable time</dt><dd>{{ \App\Models\Organisation::formatMinutes((int) $totals->billable_minutes) }} h</dd></div>
        <div><dt>Non-billable time</dt><dd>{{ \App\Models\Organisation::formatMinutes((int) $totals->minutes - (int) $totals->billable_minutes) }} h</dd></div>
    </dl>
</section>
<section class="panel" data-columns="job-time">
    <div class="panel-heading">
        <h2>Time entries</h2>
        <div class="actions">
            <details class="column-picker"><summary class="button subdued">Columns</summary>
                <div>@foreach($columns as $key => $label)<label class="check"><input type="checkbox" value="{{ $key }}" checked> {{ $label }}</label>@endforeach</div>
            </details>
            <a class="button subdued" href="{{ route('jobs.time.export', [$job] + array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}">Export CSV</a>
        </div>
    </div>
    <div class="table-wrap"><table>
        <thead><tr>
            <th scope="col" data-column="date"><a class="text-link" href="{{ $sortLink('date') }}">Date</a></th>
            <th scope="col" data-column="staff"><a class="text-link" href="{{ $sortLink('staff') }}">Staff</a></th>
            <th scope="col" data-column="task"><a class="text-link" href="{{ $sortLink('task') }}">Task</a></th>
            <th scope="col" data-column="time"><a class="text-link" href="{{ $sortLink('time') }}">Time</a></th>
            <th scope="col" data-column="billable">Billable</th>
            <th scope="col" data-column="status">Status</th>
            <th scope="col" data-column="invoice">Invoice</th>
            <th scope="col" data-column="note">Note</th>
        </tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td data-column="date">{{ \Illuminate\Support\Carbon::parse($row->entry_date)->format('j M Y') }}</td>
                <td data-column="staff">{{ $row->staff }}</td>
                <td data-column="task">{{ $row->task }}{{ $row->label ? ' · '.$row->label : '' }}</td>
                <td data-column="time">{{ \App\Models\Organisation::formatMinutes((int) $row->minutes) }}</td>
                <td data-column="billable">{{ $row->is_billable ? 'Yes' : 'No' }}</td>
                <td data-column="status"><span class="badge {{ $row->status === 'approved' ? 'green' : 'neutral' }}">{{ $row->source === 'imported' ? 'Imported' : ucfirst($row->status) }}</span></td>
                <td data-column="invoice">@if($row->invoice_id)<a class="text-link" href="{{ route('invoices.show', $row->invoice_id) }}">{{ $row->invoice_reference ?? 'INV-'.str_pad((string) $row->invoice_number, 6, '0', STR_PAD_LEFT) }}</a>@endif</td>
                <td data-column="note" class="note-cell">{{ $row->notes }}</td>
            </tr>
        @empty
            <tr><td colspan="8">No time matches these filters.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links('pagination') }}
</section>
<script src="{{ \App\Support\Asset::url('columns.js') }}" defer></script>
@endsection
