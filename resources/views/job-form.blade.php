@extends('layout')
@section('title', $job->exists ? 'Edit job' : 'New job')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ $job->exists ? route('jobs.show', $job) : route('jobs.index') }}">← {{ $job->exists ? 'Job details' : 'All jobs' }}</a>
<div class="page-heading"><div><h1>{{ $job->exists ? 'Edit job' : 'New job' }}</h1><p>Set the client, lead, billing method and budget.</p></div></div>
<section class="panel padded form-panel">
    <form method="post" action="{{ $job->exists ? route('jobs.update', $job) : route('jobs.store') }}" class="form-stack">
        @csrf
        @if($job->exists) @method('PUT') @endif
        <div class="form-grid">
            <label>Job number <input name="job_number" maxlength="50" required value="{{ old('job_number', $job->job_number) }}"></label>
            <label>Job name <input name="name" maxlength="255" required value="{{ old('name', $job->name) }}"></label>
            <label>Client <input name="client" list="client-list" maxlength="255" required value="{{ old('client', $job->client?->name) }}"></label>
            <datalist id="client-list">@foreach($clients as $client)<option value="{{ $client }}">@endforeach</datalist>
            <label>Location <input name="location" maxlength="255" value="{{ old('location', $job->location) }}"></label>
            <label>Lead <select name="manager_id"><option value="">Unassigned</option>@foreach($managers as $manager)<option value="{{ $manager->id }}" @selected(old('manager_id', $job->manager_id) == $manager->id)>{{ $manager->name }}</option>@endforeach</select></label>
            <label>State <select name="state">@foreach(['active', 'on_hold', 'completed', 'cancelled'] as $state)<option value="{{ $state }}" @selected(old('state', $job->state) === $state)>{{ Str::headline($state) }}</option>@endforeach</select></label>
            <label>Billing method <select name="billing_type"><option value="time_and_materials">Time &amp; materials</option><option value="fixed_fee" @selected(old('billing_type', $job->billing_type) === 'fixed_fee')>Fixed fee</option></select></label>
            <label>Budget amount (AUD) <input name="budget_amount" type="number" step="0.01" min="0" value="{{ old('budget_amount', $job->budget_amount) }}"></label>
            <label>Budget hours <input name="budget_hours" type="number" step="0.01" min="0" value="{{ old('budget_hours', $job->budget_hours) }}"></label>
            <label>Starting hours <input name="hours_used" type="number" step="0.01" min="0" required value="{{ old('hours_used', $job->hours_used ?? 0) }}"><small>Include only hours before the date below when counting approved timesheets.</small></label>
            <label>Count approved timesheets from <input name="timesheet_budget_from" type="date" value="{{ old('timesheet_budget_from', $job->exists ? $job->timesheet_budget_from : now(\App\Models\Organisation::timezone())->toDateString()) }}"><small>Leave blank to use starting hours only.</small></label>
        </div>
        <input type="hidden" name="show_on_dashboard" value="0">
        <label class="check"><input type="checkbox" name="show_on_dashboard" value="1" @checked(old('show_on_dashboard', $job->show_on_dashboard ?? true))> Show on overview and office wallboard</label>
        <div><button class="button primary" type="submit">{{ $job->exists ? 'Save changes' : 'Create job' }}</button></div>
    </form>
</section>
@endsection
