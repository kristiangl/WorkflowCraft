@extends('layout')
@section('title', 'Job details')
@section('mode', 'app-shell')
@section('content')
@include('jobs.header')
<section class="panel details" aria-label="Job details">
    <dl>
        <div><dt>Lead</dt><dd>{{ $job->manager?->name ?? 'Unassigned' }}</dd></div>
        <div><dt>Job state</dt><dd>{{ Str::headline($job->state) }}</dd></div>
        <div><dt>Billing</dt><dd>{{ $job->billing_type === 'fixed_fee' ? 'Fixed fee' : 'Time & materials' }}</dd></div>
        <div><dt>Hours used / budget</dt><dd>{{ $job->budgetHoursUsed() }} h / {{ $job->budget_hours === null ? '—' : (float) $job->budget_hours . ' h' }}</dd></div>
        @if($job->timesheet_budget_from)
            <div><dt>Hours breakdown</dt><dd>{{ (float) $job->hours_used }} h starting + {{ $job->countedTimesheetHours() }} h approved</dd><small>From {{ \Illuminate\Support\Carbon::parse($job->timesheet_budget_from)->format('j M Y') }}</small></div>
        @endif
        <div><dt>Budget amount</dt><dd>{{ $job->budget_amount === null ? '—' : '$' . number_format($job->budget_amount, 2) }}</dd></div>
        @if($job->category)<div><dt>Category</dt><dd>{{ $job->category }}</dd></div>@endif
        @if($job->contact)<div><dt>Client contact</dt><dd>{{ $job->contact->name }}</dd></div>@endif
        @if($job->client_order_number)<div><dt>Client order number</dt><dd>{{ $job->client_order_number }}</dd></div>@endif
        @if($job->start_date)<div><dt>Start date</dt><dd>{{ $job->start_date->format('j M Y') }}</dd></div>@endif
        @if($job->due_date)<div><dt>Due date</dt><dd>{{ $job->due_date->format('j M Y') }}</dd></div>@endif
        @if($job->completed_at)<div><dt>Completed</dt><dd>{{ $job->completed_at->timezone(\App\Models\Organisation::timezone())->format('j M Y') }}</dd></div>@endif
    </dl>
    @if($job->description)<p class="latest-note">{{ $job->description }}</p>@endif
</section>
@include('partials.job-tasks')
@if($job->staff->isNotEmpty() || $job->customFieldValues->isNotEmpty() || ! empty($job->details))
    <div class="detail-grid">
        @include('partials.imported-details', ['record' => $job])
        @if($job->staff->isNotEmpty())
            <section class="panel padded"><h2>Team</h2><p>{{ $job->staff->pluck('name')->join(', ') }}</p></section>
        @endif
    </div>
@endif
<div class="detail-grid">
    <section class="panel padded" id="history">
        <h2>Status history</h2>
        @forelse($updates as $update)
            <article class="history-entry">
                <div><strong>{{ $update->author->name }}</strong> <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->timezone(\App\Models\Organisation::timezone())->format('j M Y · g:i a') }}</time></div>
                @if($update->status_label)<span class="badge {{ $statuses[$update->status_label] ?? 'neutral' }}"><i></i>{{ $update->status_label }}</span>@endif
                <p>{{ $update->note }}</p>
            </article>
        @empty
            <p>No status updates yet.</p>
        @endforelse
        {{ $updates->links('pagination') }}
    </section>
    @if(auth()->user()->is_active)
        <section class="panel padded"><h2>Post an update</h2>@include('partials.status-form')</section>
    @endif
</div>
@endsection
