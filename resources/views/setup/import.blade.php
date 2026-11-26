@extends('layout')
@section('title', 'Import data')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('setup.team') }}">← Organisation users</a>
<div class="page-heading"><div>
    <p class="setup-step">Step 3 of 3</p>
    <h1>Import existing data</h1>
    <p>Bring clients, jobs, tasks and task assignments into {{ $organisation->name ?? 'your organisation' }}.</p>
</div>
<div class="actions">
    @if($organisation->name)<a class="button subdued" href="{{ route('setup.time-import-page') }}">Import historical time</a>@endif
    <a class="button subdued" href="{{ route('dashboard') }}">Finish setup →</a>
</div>
</div>

<section class="panel padded form-panel">
    <h2>WorkflowMax by BlueRock</h2>
    @if($organisation->name === null)
        <p><a class="text-link" href="{{ route('setup.team') }}">Create your organisation</a> to preview an export.</p>
    @elseif($organisation->workflowmax_imported_at)
        <p>A WorkflowMax export has already been imported into this installation.</p>
    @else
        <p>Choose an organisation export ZIP. Previewing checks the records and links before saving anything.</p>
        <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('setup.preview') }}" data-import-form data-import-url="{{ route('setup.import') }}">
            @csrf
            <label>Export ZIP <input id="archive" type="file" name="archive" accept=".zip,application/zip" required></label>
            <div class="actions">
                <button class="button subdued" type="submit">Preview archive</button>
                <button class="button primary" type="button" data-confirm hidden>Import records</button>
            </div>
            <div data-results aria-live="polite"></div>
        </form>
        <noscript><p>Enable JavaScript to preview and import the archive.</p></noscript>
        <script src="{{ asset('workflowmax-import.js') }}" defer></script>
    @endif
</section>
@endsection
