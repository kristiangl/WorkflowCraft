@extends('layout')
@section('title', 'Invoice layout')
@section('mode', 'app-shell')
@section('content')
@php($blank = ['columns' => ['type' => 'columns', 'columns' => [['content' => 'text', 'text' => '', 'align' => 'left'], ['content' => 'text', 'text' => '', 'align' => 'right']]],
    'heading' => ['type' => 'heading', 'text' => '', 'size' => 14, 'align' => 'left'], 'text' => ['type' => 'text', 'text' => '', 'align' => 'left'],
    'details' => ['type' => 'details', 'rows' => "Label | {InvoiceNumber}", 'columns' => 2], 'table' => ['type' => 'table', 'source' => 'Task', 'title' => '', 'show_header' => true, 'borders' => 'lines',
        'columns' => [['heading' => 'Description', 'cell' => '{Description}', 'align' => 'left', 'width' => 70], ['heading' => 'Amount', 'cell' => '{Amount}', 'align' => 'right', 'width' => 30]]],
    'totals' => ['type' => 'totals', 'rows' => "Subtotal | \${InvoiceSubTotal}\nGST | \${InvoiceTaxTotal}\nTotal | \${InvoiceTotal}", 'width' => 40],
    'divider' => ['type' => 'divider'], 'spacer' => ['type' => 'spacer', 'height' => 6], 'page_break' => ['type' => 'page_break']])
<a class="text-link back" href="{{ route('templates.index') }}">← Document templates</a>
<div class="page-heading"><div><h1>Invoice layout</h1><p>Design the invoice PDF. Choose it as the invoice PDF layout under <a class="text-link" href="{{ route('settings.edit') }}">Settings</a>.</p></div>
    <form method="post" action="{{ route('templates.layout.preset') }}" class="actions" onsubmit="return confirm('Replace the blocks with this starting point? Page settings and the logo are kept.')">
        @csrf
        <select name="preset" class="inline-select"><option value="letterhead">Letterhead invoice</option><option value="simple">Simple invoice</option></select>
        <button class="button subdued">Start from</button>
    </form>
</div>
@include('partials.settings-tabs')
<noscript><p class="errors">The layout builder needs JavaScript.</p></noscript>
<div class="layout-builder">
    <div>
        <section class="panel padded form-panel">
            <h2>Logo</h2>
            <form method="post" action="{{ route('templates.layout.logo') }}" enctype="multipart/form-data" class="actions">
                @csrf
                <input type="file" name="logo" accept="image/png,image/jpeg" required aria-label="Logo image">
                <button class="button subdued">{{ $hasLogo ? 'Replace logo' : 'Upload logo' }}</button>
            </form>
            @if($hasLogo)<form method="post" action="{{ route('templates.layout.logo.remove') }}">@csrf @method('DELETE')<button class="button subdued">Remove logo</button></form>@endif
            <p class="muted">PNG or JPEG up to 2 MB. Put it in a Columns block by choosing “Logo” as a column’s content.</p>
        </section>

        <form method="post" action="{{ route('templates.layout.update') }}" id="layout-form" data-layout-form>
            @csrf
            <section class="panel padded form-panel">
                <h2>Page</h2>
                <div class="form-grid">
                    @foreach(['margin_top' => 'Top margin', 'margin_right' => 'Right margin', 'margin_bottom' => 'Bottom margin', 'margin_left' => 'Left margin'] as $key => $label)
                        <label>{{ $label }} (mm) <input type="number" name="layout[page][{{ $key }}]" min="0" max="60" value="{{ $layout['page'][$key] }}"></label>
                    @endforeach
                    <label>Font <select name="layout[page][font]">@foreach(\App\Services\Templates\InvoiceLayout::FONTS as $font => $label)<option value="{{ $font }}" @selected($layout['page']['font'] === $font)>{{ $label }}</option>@endforeach</select></label>
                    <label>Text size (pt) <input type="number" name="layout[page][size]" min="6" max="16" step="0.5" value="{{ $layout['page']['size'] }}"></label>
                    <label>Text colour <input type="color" name="layout[page][colour]" value="{{ $layout['page']['colour'] }}"></label>
                    <label>Accent colour <input type="color" name="layout[page][accent]" value="{{ $layout['page']['accent'] }}"></label>
                    <label>Line colour <input type="color" name="layout[page][line]" value="{{ $layout['page']['line'] }}"></label>
                    <label>Logo width (mm) <input type="number" name="layout[logo][width]" min="10" max="180" value="{{ $layout['logo']['width'] }}"></label>
                </div>
                <label>Footer <textarea name="layout[footer][text]" rows="2">{{ $layout['footer']['text'] }}</textarea></label>
                <input type="hidden" name="layout[footer][page_numbers]" value="0">
                <label class="check"><input type="checkbox" name="layout[footer][page_numbers]" value="1" @checked($layout['footer']['page_numbers'])> Page numbers</label>
            </section>

            <section class="panel padded form-panel">
                <h2>Blocks</h2>
                <div data-blocks>
                    @foreach($layout['blocks'] as $block)@include('templates.layout-block', ['block' => $block])@endforeach
                </div>
                <div class="actions">
                    <select data-new-block class="inline-select">@foreach(\App\Services\Templates\InvoiceLayout::BLOCKS as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select>
                    <button type="button" class="button subdued" data-add-block>+ Add block</button>
                </div>
                @foreach($blank as $type => $block)<template data-block-template="{{ $type }}">@include('templates.layout-block', ['block' => $block])</template>@endforeach
                <template data-column-template="columns"><div class="layout-column" data-column>
                    <label>Content <select name="layout[blocks][__B__][columns][__C__][content]"><option value="text">Text</option><option value="logo">Logo</option></select></label>
                    <label>Text <textarea name="layout[blocks][__B__][columns][__C__][text]" rows="4"></textarea></label>
                    <label>Align <select name="layout[blocks][__B__][columns][__C__][align]"><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select></label>
                    <button type="button" class="button subdued" data-remove-column>Remove column</button>
                </div></template>
                <template data-column-template="table"><div class="layout-table-column" data-column>
                    <input name="layout[blocks][__B__][columns][__C__][heading]" aria-label="Column heading">
                    <textarea name="layout[blocks][__B__][columns][__C__][cell]" rows="2" aria-label="Cell"></textarea>
                    <select name="layout[blocks][__B__][columns][__C__][align]"><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select>
                    <input type="number" name="layout[blocks][__B__][columns][__C__][width]" min="0" max="100" value="0" aria-label="Width">
                    <button type="button" class="button subdued" data-remove-column aria-label="Remove column">×</button>
                </div></template>
            </section>

            <details class="panel padded">
                <summary><strong>Fields you can use</strong></summary>
                <p>Write fields in braces, like {ClientName}. Dates take a format: {InvoiceDate:j M Y} or {InvoiceDate:d/m/Y}. A line whose fields are all empty is left out. In a table, row fields such as {Description} or {TimeDecimal} fill each row, and any field below works too.</p>
                @foreach($catalogue as $group => $fields)
                    <h3>{{ str_replace(['TableStart:', ' … TableEnd:Task', ' … TableEnd:Time', ' … TableEnd:Cost', ' … TableEnd:Item', ' … TableEnd:Payment'], ['', '', '', '', '', ''], $group) }}</h3>
                    <p class="field-list">@foreach($fields as $field => $description)<code title="{{ $description }}">{{ '{'.$field.'}' }}</code> @endforeach</p>
                @endforeach
            </details>

            <div class="settings-save actions">
                <button class="button primary">Save layout</button>
                <label class="inline-label">Preview with <select name="invoice" class="inline-select">@foreach($invoices as $invoice)<option value="{{ $invoice->id }}">{{ $invoice->number() }} · {{ $invoice->client_name }}</option>@endforeach</select></label>
                <button type="submit" class="button subdued" formaction="{{ route('templates.layout.preview') }}" formtarget="layout-preview">Update preview</button>
                <button type="submit" class="button subdued" name="format" value="pdf" formaction="{{ route('templates.layout.preview') }}" formtarget="_blank" data-pdf>Download PDF</button>
            </div>
        </form>
    </div>
    <div class="layout-preview">
        <iframe name="layout-preview" title="Invoice layout preview" src="about:blank"></iframe>
    </div>
</div>
<script src="{{ \App\Support\Asset::url('layout-builder.js') }}" defer></script>
@endsection
