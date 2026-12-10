@extends('layout')
@section('title', 'Import data')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div>
    <h1>Import existing data</h1>
    <p>Bring clients, contacts, jobs, tasks, invoices, payments, costs and historical time into {{ $organisation->name ?? 'your organisation' }}.</p>
</div>
<div class="actions">
    @if($organisation->name)<a class="button subdued" href="{{ route('setup.time-import-page') }}">Import historical time</a>@endif
    <a class="button subdued" href="{{ route('dashboard') }}">Finish setup →</a>
</div>
</div>
@include('partials.settings-tabs')

<section class="panel padded form-panel">
    <h2>WorkflowMax by BlueRock</h2>
    @if($organisation->name === null)
        <p><a class="text-link" href="{{ route('setup.team') }}">Create your organisation</a> to preview an export.</p>
    @else
        <p>Choose an organisation export ZIP. Previewing checks the records and links before saving anything.</p>
        @if($organisation->workflowmax_imported_at)
            <p>An export was imported before. Importing again adds anything missing and leaves existing records and your edits unchanged.</p>
        @endif
        <p>After previewing, choose for each WorkflowMax staff member whether to assign them to an existing member, create a staff account, or leave them out.</p>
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
        <script src="{{ \App\Support\Asset::url('workflowmax-import.js') }}" defer></script>
    @endif
</section>

@if($organisation->name)
<section class="panel padded form-panel" id="switch-over">
    <h2>Switch-over date</h2>
    <p>The day you started recording time in WorkflowCraft. Imported WorkflowMax time on or after this date moves onto people’s timesheets as normal entries they can edit and submit, and it’s paid and invoiced here once approved. Earlier time stays as read-only history, since WorkflowMax already paid and invoiced it.</p>
    <form class="form-stack" method="post" action="{{ route('setup.cutover') }}">
        @csrf @method('PUT')
        <label>Switched from WorkflowMax on <input type="date" name="time_cutover" value="{{ old('time_cutover', $organisation->setting('time_cutover')) }}"></label>
        <p class="muted">Imports run later move matching time onto timesheets the same way. Entries on submitted or approved timesheets, or on locked dates, stay as history. Clearing the date doesn’t move anything back.</p>
        <div><button class="button primary">Save and move time</button></div>
    </form>
</section>

<section class="panel padded form-panel">
    <h2>Reset imported data</h2>
    <p>Remove {{ $organisation->name }}’s clients, contacts, jobs, tasks, timesheets, imported time, expenses and receipts, invoices, payments and custom fields, so an export can be imported from scratch. Accounts, team members, pay rates, leave, settings and document templates are kept.</p>
    @if($resetBlocker)
        <p class="errors">{{ $resetBlocker }}</p>
    @else
        <form class="form-stack" method="post" action="{{ route('setup.reset') }}" onsubmit="return confirm('Permanently remove these records?')">
            @csrf
            <p>{{ $sqlite ? 'A copy of the database is saved to the backup folder first.' : 'Take a database backup before continuing. This cannot be undone from WorkflowCraft.' }}</p>
            @unless($sqlite)
                <label class="check"><input type="checkbox" name="backed_up" value="1" required> I have a current database backup</label>
            @endunless
            <label>Type <strong>{{ $organisation->name }}</strong> to confirm <input name="confirm" autocomplete="off" required></label>
            <div><button class="button subdued">Reset imported data</button></div>
        </form>
    @endif
</section>
@endif
@endsection
