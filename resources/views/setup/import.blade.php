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

@if($organisation->name)
<section class="panel padded form-panel" id="workflowmax-api">
    <h2>WorkflowMax API connection</h2>
    <p>Connect straight to your WorkflowMax account to import its full history, including which time has been invoiced. This replaces the export ZIP below.</p>
    @error('workflowmax')<div class="errors" role="alert">{{ $message }}</div>@enderror
    @if($connection?->connected())
        <p class="notice">Connected to {{ $connection->account_name ?? 'WorkflowMax' }}{{ $connection->connected_at ? ' since '.$connection->connected_at->timezone(\App\Models\Organisation::timezone())->format('j M Y') : '' }}.</p>
        <div class="actions">
            <form method="post" action="{{ route('setup.workflowmax.test') }}">@csrf<button class="button subdued">Test connection</button></form>
            <form method="post" action="{{ route('setup.workflowmax.connect') }}">@csrf<button class="button subdued">Reconnect</button></form>
            <form method="post" action="{{ route('setup.workflowmax.disconnect') }}" onsubmit="return confirm('Disconnect WorkflowMax and remove its app details?')">@csrf @method('DELETE')<button class="button subdued">Disconnect</button></form>
        </div>
        @if($connection->synced_at)
        <h3>Resync from WorkflowMax</h3>
        <p>Last synced {{ $connection->synced_at->timezone(\App\Models\Organisation::timezone())->format('j M Y, g:i a') }}. While you’re still working in WorkflowMax, resync to bring in what’s new or changed there: new staff, clients, jobs, invoices, payments and time are added, and records brought in from WorkflowMax take its current values.</p>
        <p>Time changed or deleted in WorkflowMax is changed or removed here too, unless it has been paid, falls in a locked period, was invoiced here or is on a timesheet that’s been submitted. Draft invoices pick up their new lines; approved ones keep theirs and only their status, dates and payments follow WorkflowMax.</p>
        <p class="muted">The resync downloads everything again at WorkflowMax’s limit of 60 requests a minute, so it can take a few minutes. Keep this page open until the preview appears; nothing changes until you apply it.</p>
        @else
        <h3>Import from WorkflowMax</h3>
        <p>Brings in staff, clients, contacts, jobs, tasks, invoices, payments, costs and every time entry. Records already here, including anything from an earlier export, are matched and only empty fields are filled in.</p>
        <p>Time goes onto people’s timesheets as normal entries, linked to the invoices that billed it, so it can be edited and is never billed twice. Timesheets for periods before the <a class="text-link" href="#switch-over">switch-over date</a> (or before today, if there isn’t one) are approved. Time already imported as history moves onto them.</p>
        <p class="muted">The download runs at WorkflowMax’s limit of 60 requests a minute, so a long history can take a few minutes. Keep this page open until the preview appears.</p>
        @endif
        <form class="form-stack" method="post" action="{{ route('setup.workflowmax.preview') }}" data-import-form data-import-mode="api" @if($connection->synced_at) data-fresh="1" @endif
            data-import-url="{{ route('setup.workflowmax.import') }}" data-download-url="{{ route('setup.workflowmax.download') }}">
            @csrf
            <div class="actions">
                <button class="button {{ $connection->synced_at ? 'primary' : 'subdued' }}" type="submit">{{ $connection->synced_at ? 'Resync from WorkflowMax' : 'Preview import' }}</button>
                <button class="button primary" type="button" data-confirm hidden>{{ $connection->synced_at ? 'Apply changes' : 'Import records' }}</button>
                <button class="button subdued" type="button" data-refresh hidden>Download again</button>
            </div>
            <div data-results aria-live="polite"></div>
        </form>
    @else
        <ol class="steps">
            <li>In the WorkflowMax Developer Portal, create an app with this <strong>Redirect URL</strong>:
                <input type="text" readonly value="{{ \App\Services\WorkflowMaxApi\WorkflowMaxClient::redirectUri() }}" onclick="this.select()" aria-label="Redirect URL"></li>
            <li>Paste the app’s Client ID and Client Secret below and save. The secret is stored encrypted.</li>
            <li>Choose <strong>Connect to WorkflowMax</strong> and approve access. You need the “Authorize 3rd Party Full Access” privilege in WorkflowMax.</li>
        </ol>
        <form class="form-stack" method="post" action="{{ route('setup.workflowmax.credentials') }}">
            @csrf @method('PUT')
            <div class="form-grid">
                <label>Client ID <input name="client_id" value="{{ old('client_id', $connection?->client_id) }}" autocomplete="off" required></label>
                <label>Client Secret <input name="client_secret" type="password" autocomplete="new-password" placeholder="{{ $connection ? 'Saved. Leave blank to keep it' : '' }}" @unless($connection) required @endunless></label>
            </div>
            <div><button class="button subdued">Save app details</button></div>
        </form>
        @if($connection)
            <form method="post" action="{{ route('setup.workflowmax.connect') }}">@csrf<button class="button primary">Connect to WorkflowMax</button></form>
        @endif
    @endif
</section>
@endif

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
    @endif
</section>

@if($organisation->name)
<section class="panel padded form-panel" id="switch-over">
    <h2>Switch-over date</h2>
    <p>The day you started recording time in WorkflowCraft. Imported WorkflowMax time on or after this date moves onto people’s timesheets as normal entries they can edit and submit, and it’s paid and invoiced here once approved. Earlier time from an export stays as read-only history, since WorkflowMax already paid and invoiced it; the API import puts it on approved timesheets instead.</p>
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
@if($organisation->name)<script src="{{ \App\Support\Asset::url('workflowmax-import.js') }}" defer></script>@endif
@endsection
