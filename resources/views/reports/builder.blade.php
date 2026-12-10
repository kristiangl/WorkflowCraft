@extends('layout')
@section('title', $report->exists ? 'Edit report' : 'New report')
@section('mode', 'app-shell')
@section('content')
@php($definition = $report->definition ?? [])
@php($selected = old('fields', $definition['fields'] ?? []))
@php($criteria = old('criteria', $definition['criteria'] ?? []))
<a class="text-link back" href="{{ $report->exists ? route('reports.show', $report) : route('reports.index') }}">← {{ $report->exists ? $report->name : 'Reports' }}</a>
<div class="page-heading"><div><h1>{{ $report->exists ? 'Edit report' : 'New '.strtolower($types[$report->type]).' report' }}</h1></div></div>
<form class="report-builder" method="post" action="{{ $report->exists ? route('reports.update', $report) : route('reports.store') }}">
    @csrf @if($report->exists) @method('PUT') @endif
    <input type="hidden" name="type" value="{{ $report->type }}">
    <section class="panel padded form-panel">
        <h2>1. Name the report</h2>
        <div class="form-grid">
            <label>Report name <input name="name" value="{{ old('name', $report->name) }}" maxlength="255" required></label>
            <label>Description <input name="description" value="{{ old('description', $report->description) }}" maxlength="500"></label>
        </div>
        <p class="muted">Report type: <strong>{{ $types[$report->type] }}</strong>@unless($report->exists). Choose another type from <a class="text-link" href="{{ route('reports.index') }}">Reports → New report</a>.@endunless</p>
    </section>

    <section class="panel padded form-panel">
        <h2>2. Choose fields</h2>
        <p class="muted">Tick the fields to show. Use the arrows to set the column order.</p>
        <ol class="field-order" data-field-order>
            @foreach(array_merge(array_values(array_intersect($selected, array_keys($fields))), array_values(array_diff(array_keys($fields), $selected))) as $key)
                <li>
                    <label class="check"><input type="checkbox" name="fields[]" value="{{ $key }}" @checked(in_array($key, $selected, true))> {{ $fields[$key]['label'] }}</label>
                    <span class="field-moves"><button type="button" class="button subdued" data-move="-1" aria-label="Move {{ $fields[$key]['label'] }} up">↑</button><button type="button" class="button subdued" data-move="1" aria-label="Move {{ $fields[$key]['label'] }} down">↓</button></span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="panel padded form-panel">
        <h2>3. Criteria</h2>
        @if($hasDates)
            <div class="form-grid">
                <label>Date range <select name="preset" data-preset>@foreach($presets as $value => $label)<option value="{{ $value }}" @selected(old('preset', $definition['preset'] ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></label>
                <label data-custom-date>From <input type="date" name="from" value="{{ old('from', $definition['from'] ?? '') }}"></label>
                <label data-custom-date>To <input type="date" name="to" value="{{ old('to', $definition['to'] ?? '') }}"></label>
            </div>
        @else
            <input type="hidden" name="preset" value="all">
        @endif
        <p>Only include rows that match <select name="match" class="inline-select"><option value="all" @selected(old('match', $definition['match'] ?? 'all') === 'all')>all</option><option value="any" @selected(old('match', $definition['match'] ?? 'all') === 'any')>any</option></select> of these conditions:</p>
        <div data-criteria>
            @foreach(array_merge($criteria, [['field' => '', 'operator' => 'equals', 'value' => '']]) as $index => $rule)
                <div class="criteria-row" data-criteria-row @if($loop->last) data-template @endif>
                    <select name="criteria[{{ $index }}][field]" aria-label="Field"><option value="">Choose a field</option>@foreach($fields as $key => $field)<option value="{{ $key }}" @selected(($rule['field'] ?? '') === $key)>{{ $field['label'] }}</option>@endforeach</select>
                    <select name="criteria[{{ $index }}][operator]" aria-label="Condition">@foreach($operators as $value => $label)<option value="{{ $value }}" @selected(($rule['operator'] ?? 'equals') === $value)>{{ $label }}</option>@endforeach</select>
                    <input name="criteria[{{ $index }}][value]" value="{{ $rule['value'] ?? '' }}" maxlength="255" aria-label="Value" placeholder="Value">
                    <button type="button" class="button subdued" data-remove aria-label="Remove condition">×</button>
                </div>
            @endforeach
        </div>
        <button type="button" class="button subdued" data-add-criteria>+ Add condition</button>
        <p class="muted">Amounts are in dollars and times in hours. Dates can be typed as 2026-11-30 or 30 Nov 2026. Yes/no fields match “yes” or “no”.</p>
    </section>

    <section class="panel padded form-panel">
        <h2>4. Rows</h2>
        <div class="form-grid">
            <label>Sort by <select name="sort"><option value="">Default</option>@foreach($fields as $key => $field)<option value="{{ $key }}" @selected(old('sort', $definition['sort'] ?? '') === $key)>{{ $field['label'] }}</option>@endforeach</select></label>
            <label>Order <select name="direction"><option value="asc" @selected(old('direction', $definition['direction'] ?? 'asc') === 'asc')>Ascending</option><option value="desc" @selected(old('direction', $definition['direction'] ?? 'asc') === 'desc')>Descending</option></select></label>
            <label>Rows are <select name="group">
                <option value="none" @selected(old('group', $definition['group'] ?? 'none') === 'none')>Not grouped</option>
                @if($hasDates)<option value="month" @selected(old('group', $definition['group'] ?? 'none') === 'month')>Totalled by month</option>@endif
                @foreach($fields as $key => $field)<option value="{{ $key }}" @selected(old('group', $definition['group'] ?? 'none') === $key)>Grouped and subtotalled by {{ strtolower($field['label']) }}</option>@endforeach
            </select></label>
        </div>
    </section>

    <section class="panel padded form-panel">
        <h2>5. Permissions</h2>
        <p class="muted">Admins can always see and edit every report. Choose other members who can see this one.</p>
        <div class="member-grid">@foreach($members as $member)<label class="check"><input type="checkbox" name="viewer_ids[]" value="{{ $member->id }}" @checked(in_array($member->id, old('viewer_ids', $report->viewer_ids ?? [])))> {{ $member->name }}</label>@endforeach</div>
        <label>Members can <select name="viewer_access">
            <option value="none" @selected(old('viewer_access', $report->viewer_access) === 'none')>run the report as saved</option>
            <option value="dates" @selected(old('viewer_access', $report->viewer_access) === 'dates')>change the date range</option>
        </select></label>
    </section>
    <div class="settings-save actions">
        <button class="button primary">Save and run report</button>
        @if($report->exists)<button class="button subdued" form="delete-report" onclick="return confirm('Delete this report?')">Delete report</button>@endif
    </div>
</form>
@if($report->exists)<form id="delete-report" method="post" action="{{ route('reports.destroy', $report) }}">@csrf @method('DELETE')</form>@endif
<script src="{{ \App\Support\Asset::url('report-builder.js') }}" defer></script>
@endsection
