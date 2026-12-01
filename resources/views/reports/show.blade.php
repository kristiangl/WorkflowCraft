@extends('layout')
@section('title', $report->name)
@section('mode', 'app-shell')
@section('content')
@php($cell = fn ($value, $field) => \App\Http\Controllers\ReportController::cell($value, $field['type']))
@php($query = $canChangeDates ? array_filter($dates, fn ($value) => $value !== null && $value !== '') : [])
<a class="text-link back" href="{{ route('reports.index') }}">← Reports</a>
<div class="page-heading">
    <div><h1>{{ $report->name }}</h1><p>{{ $report->description }}</p>
        <p class="muted">{{ number_format($result['count']) }} {{ Str::plural('row', $result['count']) }}@if($result['from'] || $result['to']) · {{ $result['from'] ? \Carbon\CarbonImmutable::parse($result['from'])->format('j M Y') : 'Start' }} – {{ $result['to'] ? \Carbon\CarbonImmutable::parse($result['to'])->format('j M Y') : 'today' }}@endif</p></div>
    <div class="actions">
        <a class="button subdued" href="{{ route('reports.export', [$report, 'csv'] + $query) }}">CSV</a>
        <a class="button subdued" href="{{ route('reports.export', [$report, 'pdf'] + $query) }}">PDF</a>
        <a class="button subdued" href="{{ route('reports.export', [$report, 'docx'] + $query) }}">Word</a>
        @if($admin)<a class="button primary" href="{{ route('reports.edit', $report) }}">Edit report</a>@endif
    </div>
</div>
@if($canChangeDates)
    <section class="panel padded">
        <form method="get" class="filter-bar">
            <label>Date range <select name="preset" onchange="this.form.querySelectorAll('[data-custom-date]').forEach(l => l.hidden = this.value !== 'custom')">@foreach($presets as $value => $label)<option value="{{ $value }}" @selected($dates['preset'] === $value)>{{ $label }}</option>@endforeach</select></label>
            <label data-custom-date @if($dates['preset'] !== 'custom') hidden @endif>From <input type="date" name="from" value="{{ $dates['from'] }}"></label>
            <label data-custom-date @if($dates['preset'] !== 'custom') hidden @endif>To <input type="date" name="to" value="{{ $dates['to'] }}"></label>
            <div><button class="button primary">Run</button></div>
        </form>
    </section>
@endif
<section class="panel">
    <div class="table-wrap"><table class="report-table">
        <thead><tr>@foreach($result['columns'] as $key => $field)<th scope="col" @class(['num' => in_array($key, $result['numeric'], true)])>{{ $field['label'] }}</th>@endforeach</tr></thead>
        <tbody>
        @php($subtotal = function (string $label, array $totals) use ($result, $cell) {
            $out = ''; $first = true;
            foreach ($result['columns'] as $key => $field) {
                if (array_key_exists($key, $totals)) { $out .= '<td class="num">'.e($cell($totals[$key], $field)).'</td>'; }
                else { $out .= '<td>'.($first ? '<strong>'.e($label).'</strong>' : '').'</td>'; $first = false; }
            }
            return $out;
        })
        @if($result['group'] === 'month')
            @forelse($result['groups'] as $group)
                <tr class="report-subtotal">{!! $subtotal($group['label'].' ('.$group['count'].')', $group['totals']) !!}</tr>
            @empty
                <tr><td colspan="{{ count($result['columns']) }}">No rows match this report.</td></tr>
            @endforelse
        @elseif($result['groups'])
            @foreach($result['groups'] as $group)
                <tr class="report-group"><th colspan="{{ count($result['columns']) }}" scope="rowgroup">{{ $group['label'] }}</th></tr>
                @foreach($group['rows'] as $row)
                    <tr>@foreach($result['columns'] as $key => $field)<td @class(['num' => in_array($key, $result['numeric'], true)])>{{ $cell($row[$key] ?? null, $field) }}</td>@endforeach</tr>
                @endforeach
                @if($result['numeric'])<tr class="report-subtotal">{!! $subtotal('Subtotal', $group['totals']) !!}</tr>@endif
            @endforeach
        @else
            @forelse(array_slice($result['rows'], 0, 2000) as $row)
                <tr>@foreach($result['columns'] as $key => $field)<td @class(['num' => in_array($key, $result['numeric'], true)])>{{ $cell($row[$key] ?? null, $field) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($result['columns']) }}">No rows match this report.</td></tr>
            @endforelse
        @endif
        </tbody>
        @if($result['numeric'] && $result['count'])
            <tfoot><tr class="report-total">{!! $subtotal('Total', $result['totals']) !!}</tr></tfoot>
        @endif
    </table></div>
    @if(! $result['groups'] && $result['count'] > 2000)<p class="padded muted">Showing the first 2,000 rows. Export the report for all {{ number_format($result['count']) }}.</p>@endif
</section>
@endsection
