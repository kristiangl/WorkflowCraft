@extends('layout')
@section('title', 'Payslips')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Payslips</h1><p>Your pay, tax, super and leave for each pay run.</p></div></div>
<section class="panel">
    <div class="table-wrap">
        <table><thead><tr><th scope="col">Paid</th><th scope="col">Pay period</th><th scope="col">Gross</th><th scope="col">Net pay</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead><tbody>
        @forelse($lines as $line)
            <tr>
                <td>{{ $line->period->paidOn()->format('j M Y') }}</td>
                <td>{{ \Carbon\CarbonImmutable::parse(substr((string) $line->period->start_date, 0, 10))->format('j M') }} – {{ \Carbon\CarbonImmutable::parse(substr((string) $line->period->end_date, 0, 10))->format('j M Y') }}</td>
                <td>${{ number_format((float) $line->gross_amount, 2) }}</td>
                <td><strong>{{ $line->net_amount !== null ? '$'.number_format((float) $line->net_amount, 2) : '–' }}</strong></td>
                <td><a class="text-link" href="{{ route('payslips.show', $line) }}">View</a> · <a class="text-link" href="{{ route('payslips.pdf', $line) }}">PDF</a></td>
            </tr>
        @empty <tr><td colspan="5"><div class="empty">No payslips yet. They appear here once a pay run that includes your time is finalised.</div></td></tr> @endforelse
        </tbody></table>
    </div>
</section>
@endsection
