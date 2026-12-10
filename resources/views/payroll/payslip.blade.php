@extends('layout')
@section('title', 'Payslip')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ $admin && $line->user_id !== auth()->id() ? route('payroll.show', $period) : route('payslips.index') }}">← {{ $admin && $line->user_id !== auth()->id() ? 'Pay run' : 'Payslips' }}</a>
<div class="page-heading">
    <div><h1>Payslip</h1><p>{{ $line->staff_name }} · paid {{ $period->paidOn()->format('j M Y') }}</p></div>
    <div class="actions"><a class="button subdued" href="{{ route('payslips.pdf', $line) }}">Download PDF</a></div>
</div>
<section class="panel padded">@include('payroll.partials.payslip')</section>
@endsection
