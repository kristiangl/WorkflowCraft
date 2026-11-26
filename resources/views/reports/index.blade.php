@extends('layout')
@section('title', 'Reports')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Reports</h1><p>Choose data, filter records and export a report for this organisation.</p></div></div>
<section class="panel padded form-panel">
    <form class="form-stack" method="get" action="{{ route('reports.index') }}">
        <label>Dataset <select name="type">@foreach($types as $value => $label)<option value="{{ $value }}" @selected($value === $type)>{{ $label }}</option>@endforeach</select></label>
        <div><button class="button subdued">Load fields</button></div>
    </form>
    <form class="form-stack task-entry" method="get" action="{{ route('reports.index') }}">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="preview" value="1">
        <fieldset class="invoice-options">
            <legend>Columns</legend>
            <div class="form-grid">
                @foreach($fields as $value => $label)
                    <label class="check"><input type="checkbox" name="columns[]" value="{{ $value }}" @checked(in_array($value, request('columns', array_keys($fields))))> {{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="form-grid">
            <label>From date <input name="from" type="date" value="{{ request('from') }}"></label>
            <label>To date <input name="to" type="date" value="{{ request('to') }}"></label>
            <label>Status filter <input name="status" maxlength="30" value="{{ request('status') }}" placeholder="e.g. approved"></label>
            <label>Group by <select name="group"><option value="">None</option>@foreach($fields as $value => $label)<option value="{{ $value }}" @selected(request('group') === $value)>{{ $label }}</option>@endforeach</select></label>
        </div>
        <div class="actions">
            <button class="button primary">Preview report</button>
            @foreach(['csv' => 'CSV', 'pdf' => 'PDF', 'docx' => 'Word'] as $value => $label)
                <button class="button subdued" name="format" value="{{ $value }}">Download {{ $label }}</button>
            @endforeach
        </div>
    </form>
</section>
@if(request()->boolean('preview'))
    <section class="panel payroll-entitlements">
        <div class="panel-heading"><h2>Report preview</h2><p>{{ $rowCount }} rows @if($rowCount > 200) · showing the first 200 @endif</p></div>
        <div class="table-wrap">
            <table><thead><tr>@foreach($headings as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead><tbody>
            @forelse(array_slice($rows, 0, 200) as $row)
                <tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>
            @empty <tr><td colspan="{{ count($headings) }}"><div class="empty">No matching records.</div></td></tr> @endforelse
            </tbody></table>
        </div>
    </section>
@endif
@endsection
