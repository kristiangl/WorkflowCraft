@extends('layout')
@section('title', $job->job_number.' financials')
@section('mode', 'app-shell')
@section('content')
@include('jobs.header')
@php($m = fn (?int $cents) => $cents === null ? '—' : \App\Services\InvoiceDocument::money($cents))
@php($h = fn (?int $minutes) => $minutes === null ? '—' : number_format($minutes / 60, 2))
@php($t = $money['totals'])
<section class="panel details" aria-label="Financial summary">
    <dl>
        <div><dt>Estimated value</dt><dd>{{ $m($t['estimated_cents']) }}</dd><small>{{ $h($t['estimated_minutes']) }} h estimated</small></div>
        <div><dt>Actual charge-out</dt><dd>{{ $m($t['charge_cents']) }}</dd><small>{{ $h($t['actual_minutes']) }} h approved or imported</small></div>
        <div><dt>Actual cost</dt><dd>{{ $m($t['cost_cents']) }}</dd><small>Labour and costs</small></div>
        <div><dt>Invoiced (ex GST)</dt><dd>{{ $m($t['invoiced_cents']) }}</dd><small>{{ $money['invoices']['count'] }} {{ Str::plural('invoice', $money['invoices']['count']) }}</small></div>
        <div><dt>Ready to bill</dt><dd>{{ $m($t['unbilled_cents']) }}</dd><small>Approved, unbilled time and costs</small></div>
        <div><dt>Outstanding</dt><dd>{{ $m($money['invoices']['outstanding_cents']) }}</dd><small>{{ $m($money['invoices']['paid_cents']) }} paid</small></div>
        @if($money['budget_cents'] !== null)
            <div><dt>Budget</dt><dd>{{ $m($money['budget_cents']) }}</dd><small>{{ $money['budget_cents'] > 0 ? round($t['charge_cents'] / $money['budget_cents'] * 100).'% used by charge-out' : '' }}</small></div>
        @endif
        @if($t['pending_minutes'])
            <div><dt>Awaiting approval</dt><dd>{{ $h($t['pending_minutes']) }} h</dd><small>Not counted above</small></div>
        @endif
    </dl>
</section>
<section class="panel">
    <div class="panel-heading"><h2>Tasks</h2><p>Estimates use each task’s charge-out rate. Imported time is valued at today’s rates and each person’s base pay rate.</p></div>
    <div class="table-wrap"><table class="money-table">
        <thead><tr>
            <th scope="col">Task</th><th scope="col">Estimated h</th><th scope="col">Actual h</th><th scope="col">Variance h</th>
            <th scope="col">Estimated</th><th scope="col">Cost</th><th scope="col">Charge-out</th><th scope="col">Invoiced</th><th scope="col">Ready to bill</th>
        </tr></thead>
        <tbody>
        @forelse($money['tasks'] as $row)
            @php($variance = $row['estimated_minutes'] === null ? null : $row['actual_minutes'] - $row['estimated_minutes'])
            <tr>
                <td>{{ $row['name'] }} @if($row['complete'])<span class="badge green">Complete</span>@endif</td>
                <td>{{ $h($row['estimated_minutes']) }}</td>
                <td>{{ $h($row['actual_minutes']) }}</td>
                <td @class(['over' => $variance !== null && $variance > 0])>{{ $variance === null ? '—' : ($variance > 0 ? '+' : '').number_format($variance / 60, 2) }}</td>
                <td>{{ $m($row['estimated_cents']) }}</td>
                <td>{{ $m($row['cost_cents']) }}</td>
                <td>{{ $m($row['charge_cents']) }}</td>
                <td>{{ $m($row['invoiced_cents']) }}</td>
                <td>{{ $m($row['unbilled_cents']) }}</td>
            </tr>
        @empty
            <tr><td colspan="9">No tasks on this job.</td></tr>
        @endforelse
            <tr>
                <td>Costs ({{ $money['costs']['count'] }})</td><td></td><td></td><td></td><td></td>
                <td>{{ $m($money['costs']['cost_cents']) }}</td><td>{{ $m($money['costs']['charge_cents']) }}</td>
                <td>{{ $m($money['costs']['invoiced_cents']) }}</td><td>{{ $m($money['costs']['unbilled_cents']) }}</td>
            </tr>
            @if($money['other_invoiced_cents'])
                <tr><td>Other invoiced lines (fixed fees and lines without a task)</td><td></td><td></td><td></td><td></td><td></td><td></td><td>{{ $m($money['other_invoiced_cents']) }}</td><td></td></tr>
            @endif
        </tbody>
        <tfoot><tr>
            <th scope="row">Total</th><th>{{ $h($t['estimated_minutes']) }}</th><th>{{ $h($t['actual_minutes']) }}</th>
            <th>{{ $t['estimated_minutes'] ? (($t['actual_minutes'] - $t['estimated_minutes']) > 0 ? '+' : '').number_format(($t['actual_minutes'] - $t['estimated_minutes']) / 60, 2) : '—' }}</th>
            <th>{{ $m($t['estimated_cents']) }}</th><th>{{ $m($t['cost_cents']) }}</th><th>{{ $m($t['charge_cents']) }}</th><th>{{ $m($t['invoiced_cents']) }}</th><th>{{ $m($t['unbilled_cents']) }}</th>
        </tr></tfoot>
    </table></div>
    @if($money['costs']['pending_cents'])<p class="padded muted">{{ $m($money['costs']['pending_cents']) }} of costs are waiting for review on the Expenses tab.</p>@endif
</section>
<section class="panel"><div class="panel-heading"><h2>Invoices</h2></div>@include('invoices.table', ['invoices' => $invoices])</section>
@endsection
