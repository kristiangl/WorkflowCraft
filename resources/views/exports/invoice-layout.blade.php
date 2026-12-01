<!doctype html>
<html lang="en-AU">
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@page { margin: {{ $page['margin_top'] }}mm {{ $page['margin_right'] }}mm {{ $page['margin_bottom'] }}mm {{ $page['margin_left'] }}mm; }
body { color: {{ $page['colour'] }}; font: {{ $page['size'] }}pt "{{ $page['font'] }}", sans-serif; line-height: 1.35; }
table { border-collapse: collapse; width: 100%; }
td, th { vertical-align: top; padding: 2.5pt 4pt; }
.columns { margin-bottom: 8pt; }
.columns td { padding: 0 4pt 0 0; }
.columns.bordered { border-bottom: 1px solid {{ $page['line'] }}; margin-bottom: 10pt; }
.columns.bordered td { padding-bottom: 8pt; }
.heading { font-weight: bold; margin: 8pt 0 6pt; }
.heading.accent { color: {{ $page['accent'] }}; }
.boxed { border: 1px solid {{ $page['line'] }}; padding: 6pt 8pt; margin: 6pt 0 8pt; }
.text { margin: 0 0 8pt; }
.details { margin: 0 0 8pt; }
.details td { padding: 2pt 6pt 2pt 0; }
.details .label { font-weight: bold; white-space: nowrap; width: 1%; }
.details.boxed td { padding: 3pt 6pt; }
.table-title { font-weight: bold; font-size: 1.15em; margin: 10pt 0 4pt; color: {{ $page['accent'] }}; }
.items { margin: 0 0 6pt; }
.items th { font-weight: bold; border-bottom: 1.2pt solid {{ $page['colour'] }}; padding: 4pt; }
.items td { padding: 4pt; }
.items.borders-lines td { border-bottom: 1px solid {{ $page['line'] }}; }
.items.borders-grid td, .items.borders-grid th { border: 1px solid {{ $page['line'] }}; }
.items tr { page-break-inside: avoid; }
thead { display: table-header-group; }
.totals { margin: 4pt 0 10pt auto; }
.totals td { padding: 2.5pt 4pt; }
.totals .amount { text-align: right; white-space: nowrap; }
.totals .grand td { font-weight: bold; border-top: 1.2pt solid {{ $page['colour'] }}; padding-top: 4pt; }
hr { border: 0; border-top: 1px solid {{ $page['line'] }}; margin: 8pt 0; }
.page-break { page-break-before: always; }
.footer { position: fixed; bottom: -{{ max(4, $page['margin_bottom'] - 6) }}mm; left: 0; right: 0; font-size: 0.8em; color: #667085; }
.footer table td { padding: 0; }
.page-number:after { content: "Page " counter(page); }
</style>
@if($screen)
    @include('exports.screen', ['margins' => [$page['margin_top'].'mm', $page['margin_right'].'mm', $page['margin_bottom'].'mm', $page['margin_left'].'mm'], 'font' => $page['font']])
    <style>.sheet .footer { position: absolute; left: {{ $page['margin_left'] }}mm; right: {{ $page['margin_right'] }}mm; bottom: {{ max(4, $page['margin_bottom'] - 6) }}mm; }</style>
    {{-- Pages split where the layout starts a new page; long tables continue on extra pages in the PDF. --}}
    @php($sheets = array_values(array_filter(explode('<div class="page-break"></div>', $body), fn ($sheet) => trim($sheet) !== '')) ?: [''])
    @foreach($sheets as $number => $sheet)
        <div class="sheet">
            {!! $sheet !!}
            @if($footer !== '' || $pageNumbers)
                <div class="footer"><table><tr><td>{!! $footer !!}</td>@if($pageNumbers)<td style="text-align:right">Page {{ $number + 1 }}</td>@endif</tr></table></div>
            @endif
        </div>
    @endforeach
@else
@if($footer !== '' || $pageNumbers)
    <div class="footer"><table><tr><td>{!! $footer !!}</td>@if($pageNumbers)<td style="text-align:right" class="page-number"></td>@endif</tr></table></div>
@endif
{!! $body !!}
@endif
</html>
