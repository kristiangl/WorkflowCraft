@php($money = fn ($cents) => \App\Services\InvoiceDocument::money($cents))
<!doctype html>
<html lang="en-AU">
<meta charset="utf-8">
<title>{{ $title }} {{ $invoice->number() }}</title>
<style>
@page { margin: 36pt 40pt 48pt; }
body { color: #162438; font: 9.5pt DejaVu Sans, sans-serif; line-height: 1.4; }
.top { width: 100%; border-collapse: collapse; margin-bottom: 26pt; }
.top td { vertical-align: top; padding: 0; }
.org { font-size: 13pt; font-weight: bold; margin-bottom: 3pt; }
.muted { color: #667085; }
h1 { color: #{{ $colour }}; font-size: 22pt; margin: 0; text-align: right; letter-spacing: .5pt; text-transform: uppercase; }
.stamp { text-align: right; font-weight: bold; color: #8b253e; font-size: 11pt; margin-top: 4pt; text-transform: uppercase; }
.stamp.paid { color: #125b45; }
.parties { width: 100%; border-collapse: collapse; margin-bottom: 18pt; }
.parties td { vertical-align: top; width: 50%; padding: 0; }
.label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .6pt; color: #667085; margin-bottom: 4pt; font-weight: bold; }
.meta { border-collapse: collapse; margin-left: auto; }
.meta td { padding: 1.5pt 0 1.5pt 12pt; }
.meta td:first-child { color: #667085; text-align: right; }
.description { margin: 0 0 14pt; white-space: pre-wrap; }
.lines { width: 100%; border-collapse: collapse; }
.lines th { background: #{{ $colour }}; color: #fff; text-align: left; padding: 6pt 7pt; font-size: 8.5pt; }
.lines td { padding: 6pt 7pt; border-bottom: 1px solid #dee7eb; vertical-align: top; }
.lines .num { text-align: right; white-space: nowrap; }
.lines tr { page-break-inside: avoid; }
thead { display: table-header-group; }
.totals { width: 45%; margin-left: auto; border-collapse: collapse; margin-top: 10pt; }
.totals td { padding: 3.5pt 7pt; }
.totals td:last-child { text-align: right; white-space: nowrap; }
.totals .grand td { font-weight: bold; font-size: 11pt; border-top: 1.5pt solid #{{ $colour }}; padding-top: 6pt; }
.totals .due td { font-weight: bold; background: #f4f7f8; }
.box { margin-top: 22pt; padding: 10pt 12pt; border: 1px solid #dee7eb; border-radius: 4pt; page-break-inside: avoid; }
.pre { white-space: pre-wrap; }
.footer { margin-top: 22pt; color: #667085; font-size: 8pt; white-space: pre-wrap; }
</style>
@if($screen ?? false)
    @include('exports.screen', ['margins' => ['36pt', '40pt', '48pt', '40pt'], 'font' => 'DejaVu Sans'])
    <div class="sheet">
@endif
<table class="top"><tr>
    <td>
        <div class="org">{{ $invoice->organisation_name }}</div>
        @if($abn)<div>ABN {{ $abn }}</div>@endif
        @if($invoice->organisation_address)<div class="muted pre">{{ $invoice->organisation_address }}</div>@endif
    </td>
    <td>
        <h1>{{ $title }}</h1>
        @if($status)<div class="stamp {{ $status === 'Paid' ? 'paid' : '' }}">{{ $status }}</div>@endif
    </td>
</tr></table>

<table class="parties"><tr>
    <td>
        <div class="label">Bill to</div>
        @foreach($billTo as $line)<div @if($loop->first) style="font-weight:bold" @endif>{{ $line }}</div>@endforeach
        @if($clientAbn)<div>ABN {{ $clientAbn }}</div>@endif
    </td>
    <td>
        <table class="meta">
            @foreach($meta as $label => $value)<tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>@endforeach
        </table>
    </td>
</tr></table>

@if($invoice->description)<p class="description">{{ $invoice->description }}</p>@endif

<table class="lines">
    <thead><tr><th>Description</th><th class="num">GST</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach($invoice->items as $item)
        <tr><td>{{ $item->description }}</td><td class="num">{{ $item->gst_rate ? $item->gst_rate.'%' : 'GST free' }}</td><td class="num">{{ $money($item->amount_cents) }}</td></tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal (ex GST)</td><td>{{ $money($totals['subtotal']) }}</td></tr>
    <tr><td>GST</td><td>{{ $money($totals['gst']) }}</td></tr>
    <tr class="grand"><td>Total (AUD)</td><td>{{ $money($totals['total']) }}</td></tr>
    @if($paid)<tr><td>Paid</td><td>{{ $money(-$paid) }}</td></tr>@endif
    @if($invoice->status !== 'void')<tr class="due"><td>Balance due</td><td>{{ $money($balance) }}</td></tr>@endif
</table>

@if($paymentInstructions && $invoice->status !== 'void' && $balance > 0)
    <div class="box"><div class="label">{{ $paymentHeading }}</div><div class="pre">{{ $paymentInstructions }}</div>
        <div class="muted" style="margin-top:4pt">Please quote {{ $invoice->number() }} with your payment.</div></div>
@endif
@if($footer !== '')<div class="footer">{{ $footer }}</div>@endif
@if($screen ?? false)</div>@endif
</html>
