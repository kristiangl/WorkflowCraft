@extends('layout')
@section('title', 'Create invoice')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('jobs.show', $job) }}">← {{ $job->name }}</a>
<div class="page-heading"><div><h1>Create draft invoice</h1><p>{{ $job->job_number }} · {{ $job->client->name }}</p></div></div>
<section class="panel padded form-panel">
    @if($counts !== null)
        <form class="form-stack" method="get" action="{{ route('jobs.invoice.create', $job) }}">
            <label>Include approved work through <input type="date" name="cutoff" value="{{ $cutoff }}" required></label>
            <div><button class="button subdued">Preview cutoff</button></div>
        </form>
        <p class="task-entry">{{ $counts[0] }} time entries and {{ $counts[1] }} expenses are available through {{ $cutoff }}.</p>
    @endif
    <form class="form-stack" method="post" action="{{ route('jobs.invoice.store', $job) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) Str::uuid()) }}">
        @if($counts !== null)
            <input type="hidden" name="cutoff_date" value="{{ $cutoff }}">
        @else
            <label>Milestone <input name="milestone" maxlength="255" value="{{ old('milestone') }}" required></label>
            <label>Amount before GST (AUD) <input type="number" name="amount" step="0.01" min="0.01" max="9999999999.99" value="{{ old('amount') }}" required></label>
        @endif
        @include('invoices.dates')
        <div><button class="button primary" @disabled($counts !== null && array_sum($counts) === 0)>Create draft</button></div>
    </form>
</section>
@endsection
