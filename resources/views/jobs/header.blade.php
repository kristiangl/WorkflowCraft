{{-- Job title, actions and tabs shared by the job's pages. --}}
@php($canManage = auth()->user()->canManageJobs())
<a class="text-link back" href="{{ route('jobs.index') }}">← All jobs</a>
<div class="page-heading">
    <div>
        <span class="job-number">{{ $job->job_number }}</span>
        <h1>{{ $job->name }}</h1>
        <p>@if($canManage)<a class="text-link" href="{{ route('clients.show', $job->client) }}">{{ $job->client->name }}</a>@else{{ $job->client->name }}@endif
            · <span class="badge neutral">{{ Str::headline($job->state) }}</span>
            @if($job->location) · {{ $job->location }} @endif</p>
    </div>
    @if($canManage)
        <div class="actions">
            <a class="button subdued" href="{{ route('jobs.edit', $job) }}">Edit job</a>
            <a class="button primary" href="{{ route('jobs.invoice.create', $job) }}">Create invoice</a>
        </div>
    @endif
</div>
<nav class="job-tabs" aria-label="Job sections">
    <a @class(['current' => request()->routeIs('jobs.show')]) href="{{ route('jobs.show', $job) }}">Information</a>
    @if($canManage)
        <a @class(['current' => request()->routeIs('jobs.time*')]) href="{{ route('jobs.time', $job) }}">Time</a>
        <a @class(['current' => request()->routeIs('jobs.financials')]) href="{{ route('jobs.financials', $job) }}">Financials</a>
    @endif
    <a @class(['current' => request()->routeIs('jobs.expenses.*')]) href="{{ route('jobs.expenses.index', $job) }}">Expenses</a>
</nav>
