@extends('layout')
@section('title', 'Invoices')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Invoices</h1><p>Review draft billing and track approved and paid invoices.</p></div></div>
<section class="panel">
    <div class="panel-heading"><h2>Invoice register</h2>
        <div class="actions">@foreach(['' => 'All', 'approved' => 'Unpaid', 'paid' => 'Paid', 'draft' => 'Draft', 'void' => 'Void'] as $value => $label)
            <a @class(['button', 'primary' => $status === $value, 'subdued' => $status !== $value]) href="{{ route('invoices.index', array_filter(['status' => $value])) }}">{{ $label }}</a>
        @endforeach</div>
    </div>
    @if($status === 'approved')<p class="padded">Outstanding: <strong>${{ number_format($outstanding / 100, 2) }}</strong></p>@endif
    @include('invoices.table', ['invoices' => $invoices])
</section>
<div class="detail-grid">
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
