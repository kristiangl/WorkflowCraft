@extends('layout')
@section('title', 'Pay period')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('payroll.index') }}">← Payroll periods</a>
<div class="page-heading">
    <div><h1>Pay period</h1><p>{{ $period->start_date }} – {{ $period->end_date }} <span class="badge {{ $period->locked_at ? 'green' : 'neutral' }}">{{ $period->locked_at ? 'Locked' : 'Open' }}</span></p></div>
    @if($period->locked_at)
        <div class="actions">@foreach(['csv' => 'CSV', 'pdf' => 'PDF', 'docx' => 'Word'] as $format => $label)<a class="button subdued" href="{{ route('payroll.export', [$period, $format]) }}">{{ $label }}</a>@endforeach</div>
    @else
        <form method="post" action="{{ route('payroll.lock', $period) }}">@csrf<button class="button primary">Lock and post payroll</button></form>
    @endif
</div>
<section class="panel">
    <div class="panel-heading"><h2>Payroll summary</h2></div>
    @if($period->locked_at)
        <div class="table-wrap">
            <table><thead><tr><th scope="col">Staff</th><th scope="col">Worked</th><th scope="col">Ordinary worked</th><th scope="col">Paid leave</th><th scope="col">Gross (AUD)</th></tr></thead><tbody>
            @forelse($period->lines as $line)
                <tr><td>{{ $line->staff_name }}</td><td>{{ number_format($line->worked_hours, 2) }} h</td><td>{{ number_format($line->ordinary_hours, 2) }} h</td><td>{{ number_format($line->paid_leave_hours, 2) }} h</td><td>${{ number_format($line->gross_amount, 2) }}</td></tr>
            @empty <tr><td colspan="5"><div class="empty">No work or leave in this period.</div></td></tr> @endforelse
            </tbody></table>
        </div>
    @else
        <div class="padded"><p>Resolve pending time and leave first. Locking posts the final hours, gross pay and leave ledger entries for this period.</p></div>
    @endif
</section>
@endsection
