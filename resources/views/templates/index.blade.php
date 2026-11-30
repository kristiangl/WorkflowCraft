@extends('layout')
@section('title', 'Document templates')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Document templates</h1><p>Brand the Word and PDF exports for this organisation.</p></div></div>
<section class="panel padded form-panel payroll-entitlements">
    <h2>Organisation details</h2>
    <form class="form-stack" method="post" action="{{ route('organisations.details') }}">
        @csrf
        @method('put')
        <div class="form-grid">
            <label>ABN <input name="abn" value="{{ old('abn', $organisation->abn) }}" inputmode="numeric" maxlength="20" placeholder="11 digits"></label>
            <label>Timezone <select name="timezone">@foreach(timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone', $organisation->timezone) === $zone)>{{ $zone }}</option>@endforeach</select></label>
        </div>
        <label>Business address <textarea name="address" rows="3" maxlength="500">{{ old('address', $organisation->address) }}</textarea></label>
        <label>How to pay <textarea name="payment_instructions" rows="4" maxlength="1000" placeholder="e.g. Bank: Example Bank&#10;BSB: 000-000  Account: 12345678&#10;Account name: Your Business Pty Ltd">{{ old('payment_instructions', $organisation->payment_instructions) }}</textarea></label>
        <p class="muted">Invoices show the ABN, address and payment details, and are titled “Tax invoice” when they include GST. The timezone sets “today” for timesheets, expenses, invoices and payroll.</p>
        <div><button class="button primary">Save organisation details</button></div>
    </form>
</section>
<section class="panel padded form-panel payroll-entitlements">
    <h2>Invoice Word template</h2>
    <p>Upload your own invoice layout as a Word document (.docx) with merge fields such as «InvoiceNumber» and «ClientName». WorkflowMax invoice templates work as they are. The Word download of every invoice uses this layout{{ $canPdf ? ', and so do PDFs' : '' }}.</p>
    @unless($canPdf)
        <p class="muted">PDFs keep the built-in layout because LibreOffice is not installed on this server. Open the Word download and save it as PDF, or ask your host to install LibreOffice and set WORKFLOWCRAFT_SOFFICE_BIN.</p>
    @endunless
    @if($invoiceWord)
        <p class="notice">A Word template is in use: {{ count($invoiceWord['fields']) }} fields{{ $invoiceWord['regions'] ? ', repeating '.implode(', ', $invoiceWord['regions']).' rows' : '' }}.
            @if($invoiceWord['unknown']) Not recognised, so they print empty: {{ implode(', ', $invoiceWord['unknown']) }}. @endif</p>
        <div class="actions">
            <a class="button subdued" href="{{ route('templates.word.download') }}">Download current template</a>
            @if($latestInvoice)<a class="button subdued" href="{{ route('invoices.export', [$latestInvoice, 'docx']) }}">Test with {{ $latestInvoice->number() }}</a>@endif
            <form method="post" action="{{ route('templates.word.remove') }}" onsubmit="return confirm('Stop using the Word template?')">@csrf @method('DELETE')<button class="button subdued">Remove template</button></form>
        </div>
    @endif
    <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('templates.word.upload') }}">
        @csrf
        <label>{{ $invoiceWord ? 'Replace with' : 'Word template' }} <input type="file" name="template" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></label>
        <div><button class="button primary">Upload template</button></div>
    </form>
    <details class="task-entry">
        <summary>Merge fields you can use</summary>
        <p>In Word, choose Insert → Quick Parts → Field → MergeField and type a field name. Put «TableStart:Task» and «TableEnd:Task» in a table row to repeat that row for each task; the same works for Time, Cost, Item and Payment. Add \b "text" to print text before a value only when it has one, and \@ "d MMM yyyy" to choose a date format.</p>
        @foreach($catalogue as $group => $fields)
            <h3>{{ $group }}</h3>
            <dl class="details-list">
                @foreach($fields as $field => $description)<div><dt><code>{{ $field }}</code></dt><dd>{{ $description }}</dd></div>@endforeach
            </dl>
        @endforeach
    </details>
</section>
@foreach($kinds as $kind => $label)
    @php($template = $templates->get($kind))
    <section class="panel padded form-panel payroll-entitlements">
        <h2>{{ $label }}</h2>
        <form class="form-stack" method="post" action="{{ route('templates.update', $kind) }}">
            @csrf
            @method('put')
            <div class="form-grid">
                <label>Title <input name="title" value="{{ $template?->title }}" placeholder="Use the export's standard title" maxlength="160"></label>
                <label>Accent colour <input type="color" name="colour" value="#{{ $template?->colour ?? '101C2D' }}" required></label>
            </div>
            <label>Footer <textarea name="footer" rows="3" maxlength="2000">{{ $template?->footer }}</textarea></label>
            <p class="muted">Use {title} to include the standard export title, {organisation} for the organisation name, or {reference} for the export reference.</p>
            <div><button class="button primary">Save {{ strtolower($label) }} template</button></div>
        </form>
    </section>
@endforeach
@endsection
