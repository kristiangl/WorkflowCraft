@extends('layout')
@section('title', 'Import historical time')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('setup.import-page') }}">← WorkflowMax import</a>
<div class="page-heading"><div><h1>Import historical time</h1><p>Match WorkflowMax time entries to the jobs and member accounts in this workspace.</p></div></div>
@include('partials.settings-tabs')
<section class="panel padded form-panel">
    <h2>WorkflowMax export</h2>
    <p>Import clients, jobs and tasks first. Staff email addresses must match accepted accounts here.</p>
    <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('setup.time-preview') }}" data-import-form data-import-mode="historical-time" data-import-url="{{ route('setup.time-import') }}">
        @csrf
        <label>Export ZIP <input type="file" name="archive" accept=".zip,application/zip" required></label>
        <div class="actions">
            <button class="button subdued" type="submit">Preview archive</button>
            <button class="button primary" type="button" data-confirm hidden>Import matched entries</button>
        </div>
        <div data-results aria-live="polite"></div>
    </form>
    <script src="{{ \App\Support\Asset::url('workflowmax-import.js') }}" defer></script>
</section>
@endsection
