@extends('layout')
@section('title', 'Pay run')
@section('mode', 'app-shell')
@section('content')
@php
    $date = fn ($value) => \Carbon\CarbonImmutable::parse(substr((string) $value, 0, 10))->format('j M Y');
    $money = fn ($value) => $value === null ? '–' : '$'.number_format((float) $value, 2);
    $hours = fn ($value) => number_format((float) $value, 2).' h';
@endphp
<a class="text-link back" href="{{ route('payroll.index') }}">← Payroll</a>
<div class="page-heading">
    <div><h1>Pay run</h1><p>{{ $date($period->start_date) }} – {{ $date($period->end_date) }}
        @if($period->locked_at) · paid {{ $period->paidOn()->format('j M Y') }} @endif
        <span class="badge {{ $period->locked_at ? 'green' : 'neutral' }}">{{ $period->locked_at ? 'Finalised' : 'Open' }}</span></p></div>
    @if($period->locked_at)
        <div class="actions">@foreach(['csv' => 'CSV', 'pdf' => 'PDF', 'docx' => 'Word'] as $format => $label)<a class="button subdued" href="{{ route('payroll.export', [$period, $format]) }}">Summary {{ $label }}</a>@endforeach
            <form method="post" action="{{ route('payroll.reopen', $period) }}" onsubmit="return confirm('Reopen this pay run? Its payslips and leave postings are removed and its time becomes unpaid, so you can correct it and finalise it again.')">@csrf<button class="button subdued">Reopen pay run</button></form></div>
    @else
        <div class="actions"><form method="post" action="{{ route('payroll.destroy', $period) }}" onsubmit="return confirm('Delete this pay run? Nothing has been paid by it.')">@csrf @method('DELETE')<button class="button subdued">Delete pay run</button></form></div>
    @endif
</div>

@if($period->locked_at)
@if($errors->has('period'))<div class="errors" role="alert"><p>{{ $errors->first('period') }}</p></div>@endif
<section class="panel">
    <div class="panel-heading"><h2>Payroll summary</h2></div>
    <div class="table-wrap">
        <table><thead><tr><th scope="col">Staff</th><th scope="col">Hours</th><th scope="col">Gross</th><th scope="col">Tax</th><th scope="col">Net pay</th><th scope="col">Super</th><th scope="col">Leave accrued</th><th scope="col"><span class="sr-only">Payslip</span></th></tr></thead><tbody>
        @forelse($period->lines as $line)
            <tr>
                <td>{{ $line->staff_name }}</td>
                <td>{{ $hours($line->worked_hours) }}@if((float) $line->paid_leave_hours) <small class="muted">+ {{ $hours($line->paid_leave_hours) }} leave</small>@endif</td>
                <td>{{ $money($line->gross_amount) }}</td>
                <td>{{ $money($line->tax_amount) }}</td>
                <td><strong>{{ $money($line->net_amount ?? ($line->tax_amount === null ? null : $line->gross_amount)) }}</strong></td>
                <td>{{ $money($line->super_amount) }}</td>
                <td>@if($line->leave){{ $hours($line->leave['annual']['accrued']) }} annual · {{ $hours($line->leave['personal']['accrued']) }} personal @else – @endif</td>
                <td><a class="text-link" href="{{ route('payslips.show', $line) }}">Payslip</a></td>
            </tr>
        @empty <tr><td colspan="8"><div class="empty">No work or leave was paid in this run.</div></td></tr> @endforelse
        </tbody></table>
    </div>
</section>
@else
<form class="pay-run-form" method="post" action="{{ route('payroll.lock', $period) }}">
    @csrf
    <section class="panel padded form-panel">
        <h2>Before you finalise</h2>
        <p>This run pays approved time and leave dated up to {{ $date($period->end_date) }} that no other run has paid, from {{ $date($draft['from']) }} on. Time approved later, or added for an earlier date, is paid in the next run as back pay.</p>
        <p>Untick anyone you don’t want to pay yet. Their time stays unpaid and is picked up by a later run, which can cover the same dates.</p>
        @if($draft['waiting'])
            <div class="notice" role="status">
                <p><strong>Waiting for approval, so not in this run:</strong></p>
                <ul>@foreach($draft['waiting'] as $person)<li>{{ $person['name'] }}: @if($person['hours']){{ $hours($person['hours']) }} on timesheets not yet approved @endif @if($person['leave']){{ $person['hours'] ? '· ' : '' }}{{ $hours($person['leave']) }} of leave not yet reviewed @endif</li>@endforeach</ul>
                <p>Approve them first to include them, or finalise now and they’ll be paid next run.</p>
            </div>
        @endif
        @if($errors->any())<div class="errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <label>Payment date <input type="date" name="payment_date" value="{{ old('payment_date', substr((string) ($period->payment_date ?? $period->end_date), 0, 10)) }}" required>
            <small>The day staff are paid. It sets the tax year for tax and year-to-date totals.</small></label>
    </section>
    <section class="panel">
        <div class="panel-heading"><h2>Pay preview</h2></div>
        <div class="table-wrap">
            <table><thead><tr><th scope="col">Pay</th><th scope="col">Staff</th><th scope="col">Hours</th><th scope="col">Gross</th><th scope="col">Tax to withhold</th><th scope="col">Super</th><th scope="col">Leave accrued</th></tr></thead><tbody>
            @forelse($draft['lines'] as $line)
                <tr>
                    <td><label><span class="sr-only">Pay {{ $line['staff_name'] }} in this run</span>
                        <input type="checkbox" name="pay[]" value="{{ $line['user_id'] }}" @checked(in_array((string) $line['user_id'], old('pay', array_map('strval', array_keys($draft['lines']))), true))></label></td>
                    <td><strong>{{ $line['staff_name'] }}</strong>
                        @foreach($line['earnings'] as $earning)<br><small class="muted">{{ $earning['label'] }}: {{ $hours($earning['hours']) }} × ${{ number_format((float) $earning['rate'], 2) }}</small>@endforeach
                        @if($line['problem'])<br><small class="errors">{{ $line['problem'] }}</small>@endif</td>
                    <td>{{ $hours($line['worked_hours']) }}@if((float) $line['paid_leave_hours']) <small class="muted">+ {{ $hours($line['paid_leave_hours']) }} leave</small>@endif</td>
                    <td>{{ $money($line['gross_amount']) }}</td>
                    <td><label><span class="sr-only">Tax to withhold for {{ $line['staff_name'] }}</span>
                        <input class="tax-input" type="number" name="tax[{{ $line['user_id'] }}]" min="0" step="0.01" value="{{ old('tax.'.$line['user_id'], $line['tax_calculated']) }}" @if($line['tax_calculated'] === null) required @endif></label>
                        <small class="muted">{{ $line['tax_basis'] }}</small></td>
                    <td>{{ $money($line['super_amount']) }} <small class="muted">{{ rtrim(rtrim($line['super_rate'], '0'), '.') }}%</small></td>
                    <td>{{ $hours($line['leave']['annual']['accrued']) }} annual<br>{{ $hours($line['leave']['personal']['accrued']) }} personal</td>
                </tr>
            @empty <tr><td colspan="7"><div class="empty">Nothing approved is waiting to be paid.</div></td></tr> @endforelse
            </tbody></table>
        </div>
        <div class="padded">
            <p class="muted">Tax is worked out from the ATO’s withholding formulas using each person’s pay details. Check it, change it if needed, then finalise. Net pay is gross less the tax entered here. Finalising creates the payslips and posts leave. If something’s wrong, reopen the run to undo it.</p>
            <button class="button primary" @disabled(! $draft['lines'])>Finalise pay run</button>
        </div>
    </section>
</form>
@endif
@endsection
