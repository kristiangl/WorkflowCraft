@extends('layout')
@section('title', 'Document templates')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Document templates</h1><p>Brand the Word and PDF exports for this organisation.</p></div></div>
<p class="notice">Organisation details, payment advice and invoice numbering are on the <a class="text-link" href="{{ route('settings.edit') }}">Settings</a> page.</p>
<section class="panel padded form-panel payroll-entitlements">
    <h2>Invoice layout</h2>
    <p>Design the invoice PDF in WorkflowCraft: logo, letterhead, details, tables of tasks, costs and time, totals and payment details. No Word or LibreOffice needed.</p>
    <div class="actions"><a class="button primary" href="{{ route('templates.layout.edit') }}">Open the layout builder</a></div>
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
            @if($latestInvoice)
                <a class="button subdued" href="{{ route('invoices.export', [$latestInvoice, 'docx']) }}">Test with {{ $latestInvoice->number() }}</a>
                <a class="button subdued" href="{{ route('invoices.preview', $latestInvoice) }}" target="_blank" rel="noopener">Preview PDF</a>
            @endif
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
