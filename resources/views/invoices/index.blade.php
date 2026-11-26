@extends('layout')
@section('title', 'Invoices')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Invoices</h1><p>Review draft billing and track approved and paid invoices.</p></div></div>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Invoice register</h2>
        @forelse($invoices as $invoice)
            <div class="task-entry task-heading">
                <div><a class="text-link" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number() }}</a><p>{{ $invoice->client_name }} · {{ $invoice->job->job_number }}</p></div>
                <span class="badge {{ in_array($invoice->status, ['approved', 'paid']) ? 'green' : 'neutral' }}">{{ ucfirst($invoice->status) }}</span>
            </div>
        @empty
            <p>No invoices yet. Open a job to create its first draft.</p>
        @endforelse
        {{ $invoices->links('pagination') }}
    </section>
    <section class="panel padded">
        <h2>Month-end drafts</h2>
        <p>Create one draft per selected job with approved, unbilled work through the end of the billing month.</p>
        @if($jobs->isNotEmpty())
            <form class="form-stack" method="post" action="{{ route('invoices.batch') }}">
                @csrf
                <label>Billing month <input name="month" type="month" value="{{ old('month', now(\App\Models\Organisation::timezone())->format('Y-m')) }}" required></label>
                <fieldset class="invoice-options">
                    <legend>Time and materials jobs</legend>
                    @foreach($jobs as $job)
                        <label class="check"><input type="checkbox" name="job_ids[]" value="{{ $job->id }}" @checked(in_array($job->id, old('job_ids', [])))> {{ $job->job_number }} · {{ $job->name }}</label>
                    @endforeach
                </fieldset>
                @include('invoices.dates')
                <div><button class="button primary">Create draft invoices</button></div>
            </form>
        @else
            <p>No time and materials jobs are available.</p>
        @endif
    </section>
</div>
@endsection
