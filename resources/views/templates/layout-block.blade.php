{{-- One block in the invoice layout builder. Names use __B__ (block) and __C__ (column) placeholders, numbered by layout-builder.js. --}}
@php($n = fn (string $field) => 'layout[blocks][__B__]['.$field.']')
@php($align = fn (string $name, ?string $value) => '<select name="'.$name.'">'.collect(['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'])->map(fn ($label, $key) => '<option value="'.$key.'"'.($value === $key ? ' selected' : '').'>'.$label.'</option>')->join('').'</select>')
<div class="layout-block" data-block>
    <input type="hidden" name="{{ $n('type') }}" value="{{ $block['type'] }}">
    <div class="layout-block-head">
        <strong>{{ \App\Services\Templates\InvoiceLayout::BLOCKS[$block['type']] }}</strong>
        <span class="field-moves">
            <button type="button" class="button subdued" data-move="-1" aria-label="Move block up">↑</button>
            <button type="button" class="button subdued" data-move="1" aria-label="Move block down">↓</button>
            <button type="button" class="button subdued" data-remove-block aria-label="Remove block">×</button>
        </span>
    </div>
    <div class="layout-block-body">
        @switch($block['type'])
            @case('columns')
                <div class="layout-columns">
                    @foreach($block['columns'] as $column)
                        <div class="layout-column" data-column>
                            <label>Content <select name="{{ $n('columns') }}[__C__][content]"><option value="text">Text</option><option value="logo" @selected($column['content'] === 'logo')>Logo</option></select></label>
                            <label>Text <textarea name="{{ $n('columns') }}[__C__][text]" rows="4">{{ $column['text'] }}</textarea></label>
                            <label>Align {!! $align('layout[blocks][__B__][columns][__C__][align]', $column['align']) !!}</label>
                            <button type="button" class="button subdued" data-remove-column>Remove column</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="button subdued" data-add-column="columns">+ Column</button>
                <label class="check"><input type="checkbox" name="{{ $n('border') }}" value="1" @checked($block['border'] ?? false)> Line underneath</label>
                @break
            @case('heading')
                <label>Text <textarea name="{{ $n('text') }}" rows="2">{{ $block['text'] }}</textarea></label>
                <div class="form-grid">
                    <label>Size (pt) <input type="number" name="{{ $n('size') }}" min="7" max="36" step="0.5" value="{{ $block['size'] }}"></label>
                    <label>Align {!! $align($n('align'), $block['align']) !!}</label>
                </div>
                <label class="check"><input type="checkbox" name="{{ $n('accent') }}" value="1" @checked($block['accent'] ?? false)> Accent colour</label>
                <label class="check"><input type="checkbox" name="{{ $n('boxed') }}" value="1" @checked($block['boxed'] ?? false)> In a box</label>
                @break
            @case('text')
                <label>Text <textarea name="{{ $n('text') }}" rows="3">{{ $block['text'] }}</textarea></label>
                <div class="form-grid">
                    <label>Size (pt, 0 = normal) <input type="number" name="{{ $n('size') }}" min="0" max="24" step="0.5" value="{{ $block['size'] ?? 0 }}"></label>
                    <label>Align {!! $align($n('align'), $block['align'] ?? 'left') !!}</label>
                </div>
                <label class="check"><input type="checkbox" name="{{ $n('bold') }}" value="1" @checked($block['bold'] ?? false)> Bold</label>
                <label class="check"><input type="checkbox" name="{{ $n('bold_first') }}" value="1" @checked($block['bold_first'] ?? false)> Bold first line</label>
                <label class="check"><input type="checkbox" name="{{ $n('boxed') }}" value="1" @checked($block['boxed'] ?? false)> In a box</label>
                @break
            @case('details')
                <label>Rows, one per line: Label | {Field} <textarea name="{{ $n('rows') }}" rows="4">{{ $block['rows'] }}</textarea></label>
                <div class="form-grid"><label>Pairs per row <input type="number" name="{{ $n('columns') }}" min="1" max="3" value="{{ $block['columns'] }}"></label></div>
                <label class="check"><input type="checkbox" name="{{ $n('boxed') }}" value="1" @checked($block['boxed'] ?? false)> In a box</label>
                @break
            @case('table')
                <div class="form-grid">
                    <label>One row per <select name="{{ $n('source') }}">@foreach(\App\Services\Templates\InvoiceLayout::SOURCES as $key => $label)<option value="{{ $key }}" @selected($block['source'] === $key)>{{ Str::singular(strtolower($label)) === 'every line' ? 'line' : Str::singular(strtolower($label)) }}</option>@endforeach</select></label>
                    <label>Title <input name="{{ $n('title') }}" value="{{ $block['title'] }}"></label>
                    <label>Borders <select name="{{ $n('borders') }}"><option value="lines">Lines between rows</option><option value="grid" @selected($block['borders'] === 'grid')>Grid</option><option value="none" @selected($block['borders'] === 'none')>None</option></select></label>
                </div>
                <div class="layout-table-columns">
                    <div class="layout-table-head"><span>Heading</span><span>Cell</span><span>Align</span><span>Width %</span><span></span></div>
                    @foreach($block['columns'] as $column)
                        <div class="layout-table-column" data-column>
                            <input name="{{ $n('columns') }}[__C__][heading]" value="{{ $column['heading'] }}" aria-label="Column heading">
                            <textarea name="{{ $n('columns') }}[__C__][cell]" rows="2" aria-label="Cell">{{ $column['cell'] }}</textarea>
                            {!! $align('layout[blocks][__B__][columns][__C__][align]', $column['align']) !!}
                            <input type="number" name="{{ $n('columns') }}[__C__][width]" min="0" max="100" value="{{ $column['width'] }}" aria-label="Width">
                            <button type="button" class="button subdued" data-remove-column aria-label="Remove column">×</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="button subdued" data-add-column="table">+ Column</button>
                <label class="check"><input type="checkbox" name="{{ $n('show_header') }}" value="1" @checked($block['show_header'] ?? false)> Show headings</label>
                <label class="check"><input type="checkbox" name="{{ $n('hide_if_empty') }}" value="1" @checked($block['hide_if_empty'] ?? false)> Leave out when there are no rows</label>
                @break
            @case('totals')
                <label>Rows, one per line: Label | {Field} (the last row is bold) <textarea name="{{ $n('rows') }}" rows="4">{{ $block['rows'] }}</textarea></label>
                <div class="form-grid"><label>Width % <input type="number" name="{{ $n('width') }}" min="20" max="100" value="{{ $block['width'] }}"></label></div>
                @break
            @case('spacer')
                <div class="form-grid"><label>Height (mm) <input type="number" name="{{ $n('height') }}" min="1" max="100" value="{{ $block['height'] ?? 6 }}"></label></div>
                @break
        @endswitch
        @unless($block['type'] === 'page_break')
            <div class="layout-block-options">
                <label class="check"><input type="checkbox" name="{{ $n('new_page') }}" value="1" @checked($block['new_page'] ?? false)> Start on a new page</label>
                <label>Only show when there are <select name="{{ $n('hide_without') }}"><option value="">(always show)</option>@foreach(\App\Services\Templates\InvoiceLayout::SOURCES as $key => $label)<option value="{{ $key }}" @selected(($block['hide_without'] ?? '') === $key)>{{ strtolower($label) }}</option>@endforeach</select></label>
            </div>
        @endunless
    </div>
</div>
