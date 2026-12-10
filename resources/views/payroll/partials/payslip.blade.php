@php
    $money = fn ($value) => $value === null ? 'Not recorded' : '$'.number_format((float) $value, 2);
    $hours = fn ($value) => number_format((float) $value, 2);
    $day = fn ($value) => \Carbon\CarbonImmutable::parse(substr((string) $value, 0, 10))->format('j M Y');
@endphp
<div class="payslip">
    <div class="payslip-head">
        <div>
            <h2>{{ $organisation->name }}</h2>
            @if($organisation->abn)<p>ABN {{ $organisation->abn }}</p>@endif
            @if($organisation->address)<p>{{ $organisation->address }}</p>@endif
        </div>
        <div class="payslip-title"><strong>Payslip</strong><p>{{ $line->staff_name }}</p></div>
    </div>
    <table class="payslip-facts"><tbody>
        <tr><th scope="row">Employee</th><td>{{ $line->staff_name }}</td><th scope="row">Pay period</th><td>{{ $day($period->start_date) }} – {{ $day($period->end_date) }}</td></tr>
        <tr><th scope="row">Base hourly rate</th><td>{{ $base !== null ? '$'.number_format((float) $base, 2) : '–' }}</td><th scope="row">Payment date</th><td>{{ $period->paidOn()->format('j M Y') }}</td></tr>
    </tbody></table>

    <h3>Earnings</h3>
    <table class="payslip-table">
        <thead><tr><th scope="col">Description</th><th scope="col" class="num">Hours</th><th scope="col" class="num">Rate</th><th scope="col" class="num">Amount</th></tr></thead>
        <tbody>
        @forelse($line->earnings ?? [] as $earning)
            <tr><td>{{ $earning['label'] }}</td><td class="num">{{ $hours($earning['hours']) }}</td><td class="num">${{ number_format((float) $earning['rate'], 2) }}</td><td class="num">${{ number_format((float) $earning['amount'], 2) }}</td></tr>
        @empty
            <tr><td>Hours worked</td><td class="num">{{ $hours($line->worked_hours) }}</td><td></td><td class="num">{{ $money($line->gross_amount) }}</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr><th scope="row" colspan="3">Gross pay</th><td class="num">{{ $money($line->gross_amount) }}</td></tr>
            <tr><th scope="row" colspan="3">PAYG tax withheld</th><td class="num">{{ $line->tax_amount === null ? 'Not recorded' : '−$'.number_format((float) $line->tax_amount, 2) }}</td></tr>
            <tr class="payslip-net"><th scope="row" colspan="3">Net pay</th><td class="num">{{ $money($line->net_amount ?? ($line->tax_amount === null ? null : $line->gross_amount)) }}</td></tr>
        </tfoot>
    </table>

    <h3>Superannuation</h3>
    <table class="payslip-table"><tbody>
        <tr><td>Employer contribution{{ $line->super_rate !== null ? ' ('.rtrim(rtrim((string) $line->super_rate, '0'), '.').'% of $'.number_format((float) $line->ote_amount, 2).' ordinary time earnings)' : '' }}</td><td class="num">{{ $money($line->super_amount) }}</td></tr>
        <tr><td colspan="2">Fund: {{ $line->super_fund ?? 'Not recorded' }}</td></tr>
    </tbody></table>

    <h3>Leave (hours)</h3>
    <table class="payslip-table">
        <thead><tr><th scope="col">Leave</th><th scope="col" class="num">Accrued this pay</th><th scope="col" class="num">Taken this pay</th><th scope="col" class="num">Balance</th></tr></thead>
        <tbody>
        @if($line->leave)
            @foreach(\App\Services\Payroll::LEAVE_LABELS as $type => $label)
                <tr><td>{{ $label }}</td><td class="num">{{ $hours($line->leave[$type]['accrued']) }}</td><td class="num">{{ $hours($line->leave[$type]['taken']) }}</td><td class="num">{{ $hours($line->leave[$type]['balance']) }}</td></tr>
            @endforeach
        @else
            <tr><td colspan="4">Not recorded for this pay.</td></tr>
        @endif
        </tbody>
    </table>

    <h3>Year to date</h3>
    <table class="payslip-table">
        <thead><tr><th scope="col" class="num">Gross</th><th scope="col" class="num">Tax withheld</th><th scope="col" class="num">Net</th><th scope="col" class="num">Super</th></tr></thead>
        <tbody><tr><td class="num">${{ number_format($ytd['gross'], 2) }}</td><td class="num">${{ number_format($ytd['tax'], 2) }}</td><td class="num">${{ number_format($ytd['net'], 2) }}</td><td class="num">${{ number_format($ytd['super'], 2) }}</td></tr></tbody>
    </table>
    @if($line->tax_basis)<p class="payslip-note">Tax: {{ $line->tax_basis }}.</p>@endif
</div>
