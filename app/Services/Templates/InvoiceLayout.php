<?php

namespace App\Services\Templates;

use DateTimeInterface;

/**
 * Invoice layouts designed in WorkflowCraft: page settings plus an ordered list of blocks, rendered to HTML for
 * the PDF engine. Text uses {FieldName} merge fields (the same names as Word templates), {FieldName:j M Y} for a
 * date format, and drops any line whose fields are all empty.
 */
class InvoiceLayout
{
    public const BLOCKS = [
        'columns' => 'Columns', 'heading' => 'Heading', 'text' => 'Text', 'details' => 'Details grid', 'table' => 'Table',
        'totals' => 'Totals', 'divider' => 'Divider line', 'spacer' => 'Space', 'page_break' => 'Page break',
    ];

    public const SOURCES = ['Task' => 'Tasks', 'Cost' => 'Costs', 'Time' => 'Time entries', 'Item' => 'Every line', 'Payment' => 'Payments'];

    public const FONTS = ['DejaVu Sans' => 'Sans serif', 'DejaVu Serif' => 'Serif', 'Helvetica' => 'Helvetica', 'Times-Roman' => 'Times', 'DejaVu Sans Mono' => 'Monospace'];

    public static function defaults(): array
    {
        return [
            'page' => ['margin_top' => 15, 'margin_right' => 15, 'margin_bottom' => 18, 'margin_left' => 15, 'font' => 'DejaVu Sans', 'size' => 9,
                'colour' => '#162438', 'accent' => '#126654', 'line' => '#C9D3D8'],
            'logo' => ['width' => 60],
            'footer' => ['text' => '', 'page_numbers' => true],
            'blocks' => self::preset('letterhead')['blocks'],
        ];
    }

    /** Starting points. "letterhead" follows the structure of a typical WorkflowMax Word invoice. */
    public static function preset(string $name): array
    {
        $col = fn (string $heading, string $cell, string $align = 'left', int $width = 0) => compact('heading', 'cell', 'align', 'width');
        $blocks = match ($name) {
            'simple' => [
                ['type' => 'columns', 'columns' => [['content' => 'logo', 'text' => '', 'align' => 'left'],
                    ['content' => 'text', 'text' => "{OrganisationName}\nABN {OrganisationABN}\n{OrganisationAddress}", 'align' => 'right']]],
                ['type' => 'heading', 'text' => '{InvoiceTitle}', 'size' => 20, 'align' => 'right', 'accent' => true],
                ['type' => 'columns', 'columns' => [['content' => 'text', 'text' => "Bill to\n{ClientName}\nAttention: {ContactName}\n{ClientBillingAddress}", 'align' => 'left'],
                    ['content' => 'text', 'text' => "Invoice {InvoiceNumber}\nDate {InvoiceDate}\nDue {InvoiceDueDate}\nJob {JobNumber} {JobName}", 'align' => 'right']]],
                ['type' => 'table', 'source' => 'Item', 'title' => '', 'show_header' => true, 'borders' => 'lines', 'columns' => [
                    $col('Description', '{Description}', 'left', 70), $col('GST', '{TaxRate}', 'right', 10), $col('Amount', '${Amount}', 'right', 20)]],
                ['type' => 'totals', 'rows' => "Subtotal | \${InvoiceSubTotal}\nGST | \${InvoiceTaxTotal}\nTotal | \${InvoiceTotal}\nPaid | \${InvoiceAmountPaid}\nBalance due | \${InvoiceAmountDue}", 'width' => 45],
                ['type' => 'text', 'text' => "{PaymentAdviceHeading}\n{PaymentAdviceText}", 'boxed' => true, 'bold_first' => true],
            ],
            default => [
                ['type' => 'columns', 'border' => true, 'columns' => [['content' => 'logo', 'text' => '', 'align' => 'left'],
                    ['content' => 'text', 'text' => "{OrganisationAddress}\nABN {OrganisationABN}", 'align' => 'right']]],
                ['type' => 'columns', 'columns' => [['content' => 'text', 'text' => "{ContactName}\n{ClientName}\nABN: {ClientABN}\n{ClientBillingAddress}", 'align' => 'left'],
                    ['content' => 'text', 'text' => '', 'align' => 'left']]],
                ['type' => 'details', 'columns' => 1, 'rows' => "Please refer: | {ContactName}\nOrder no / fee agreement: | {OrderNumber}"],
                ['type' => 'heading', 'text' => "{InvoiceTitle}: ABN {OrganisationABN}\n{InvoiceDate}", 'size' => 11, 'align' => 'center', 'boxed' => true],
                ['type' => 'details', 'columns' => 2, 'boxed' => true, 'rows' => "Invoice number: | {InvoiceNumber}\nInvoice cut-off date: | {InvoiceCutoffDate}\nProject number: | {JobNumber}\nProject name: | {JobName}"],
                ['type' => 'text', 'text' => '{InvoiceDescription}'],
                ['type' => 'text', 'text' => "PROFESSIONAL FEE\n{ClientCustom Professional Fee}", 'bold_first' => true],
                ['type' => 'table', 'source' => 'Task', 'title' => '{OrganisationName} fees', 'show_header' => true, 'borders' => 'lines', 'columns' => [
                    $col('Description', "{Description}\n{Note}", 'left', 55), $col('Quantity', '{TimeDecimal}', 'right', 15),
                    $col('Rate', '{Rate}', 'right', 15), $col('Time based fee', '{Amount}', 'right', 15)]],
                ['type' => 'table', 'source' => 'Cost', 'title' => '', 'show_header' => false, 'borders' => 'lines', 'hide_if_empty' => true, 'columns' => [
                    $col('Description', "{Description}\n{Note}", 'left', 55), $col('Quantity', '{Quantity}', 'right', 15),
                    $col('Rate', '{Rate}', 'right', 15), $col('Amount', '{Amount}', 'right', 15)]],
                ['type' => 'totals', 'rows' => "Subtotal | \${InvoiceSubTotal}\n{PreferenceTaxName} | \${InvoiceTaxTotal}\nTotal | \${InvoiceTotal}\nAmount due | \${InvoiceAmountDue}", 'width' => 40],
                ['type' => 'text', 'text' => 'Payment is due by {InvoiceDueDate}.', 'align' => 'center', 'bold' => true],
                ['type' => 'text', 'text' => "{PaymentAdviceHeading}\n{PaymentAdviceText}", 'boxed' => true, 'align' => 'center', 'bold_first' => true],
                ['type' => 'heading', 'text' => 'Schedule of professional time', 'size' => 12, 'align' => 'left', 'new_page' => true, 'hide_without' => 'Time'],
                ['type' => 'table', 'source' => 'Time', 'title' => '', 'show_header' => true, 'borders' => 'grid', 'hide_if_empty' => true, 'columns' => [
                    $col('Description', "{Name}\n{Note}", 'left', 60), $col('Date', '{Date}', 'right', 25), $col('Time', '{TimeDecimal}', 'right', 15)]],
                ['type' => 'table', 'source' => 'Task', 'title' => '', 'show_header' => false, 'borders' => 'grid', 'hide_without' => 'Time', 'columns' => [
                    $col('Task', 'Total {Description}', 'left', 85), $col('Time', '{TimeDecimal}', 'right', 15)]],
            ],
        };

        return ['blocks' => $blocks];
    }

    /** Clean a layout submitted from the builder, keeping only known settings. */
    public static function clean(array $input): array
    {
        $defaults = self::defaults();
        $colour = fn ($value, $fallback) => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value) ? strtoupper($value) : $fallback;
        $number = fn ($value, $min, $max, $fallback) => is_numeric($value) ? max($min, min($max, (float) $value)) : $fallback;
        $text = fn ($value, $limit = 5000) => mb_substr(str_replace("\r\n", "\n", (string) ($value ?? '')), 0, $limit);
        $align = fn ($value) => in_array($value, ['left', 'center', 'right'], true) ? $value : 'left';
        $page = $input['page'] ?? [];
        $layout = [
            'page' => [
                'margin_top' => $number($page['margin_top'] ?? null, 0, 60, 15), 'margin_right' => $number($page['margin_right'] ?? null, 0, 60, 15),
                'margin_bottom' => $number($page['margin_bottom'] ?? null, 0, 60, 18), 'margin_left' => $number($page['margin_left'] ?? null, 0, 60, 15),
                'font' => array_key_exists($page['font'] ?? '', self::FONTS) ? $page['font'] : 'DejaVu Sans',
                'size' => $number($page['size'] ?? null, 6, 16, 9),
                'colour' => $colour($page['colour'] ?? null, $defaults['page']['colour']), 'accent' => $colour($page['accent'] ?? null, $defaults['page']['accent']),
                'line' => $colour($page['line'] ?? null, $defaults['page']['line']),
            ],
            'logo' => ['width' => $number($input['logo']['width'] ?? null, 10, 180, 60)],
            'footer' => ['text' => $text($input['footer']['text'] ?? ''), 'page_numbers' => (bool) ($input['footer']['page_numbers'] ?? false)],
            'blocks' => [],
        ];
        foreach (array_slice(array_values($input['blocks'] ?? []), 0, 60) as $block) {
            $type = $block['type'] ?? '';
            if (! array_key_exists($type, self::BLOCKS)) {
                continue;
            }
            $clean = ['type' => $type, 'new_page' => (bool) ($block['new_page'] ?? false),
                'hide_without' => array_key_exists($block['hide_without'] ?? '', self::SOURCES) ? $block['hide_without'] : ''];
            $clean += match ($type) {
                'columns' => ['border' => (bool) ($block['border'] ?? false), 'columns' => array_map(fn ($column) => [
                    'content' => ($column['content'] ?? 'text') === 'logo' ? 'logo' : 'text', 'text' => $text($column['text'] ?? ''), 'align' => $align($column['align'] ?? 'left'),
                ], array_slice(array_values($block['columns'] ?? []), 0, 3) ?: [['content' => 'text', 'text' => '', 'align' => 'left']])],
                'heading' => ['text' => $text($block['text'] ?? '', 500), 'size' => $number($block['size'] ?? null, 7, 36, 14), 'align' => $align($block['align'] ?? 'left'),
                    'accent' => (bool) ($block['accent'] ?? false), 'boxed' => (bool) ($block['boxed'] ?? false)],
                'text' => ['text' => $text($block['text'] ?? ''), 'align' => $align($block['align'] ?? 'left'), 'size' => $number($block['size'] ?? null, 0, 24, 0),
                    'bold' => (bool) ($block['bold'] ?? false), 'bold_first' => (bool) ($block['bold_first'] ?? false), 'boxed' => (bool) ($block['boxed'] ?? false)],
                'details' => ['rows' => $text($block['rows'] ?? ''), 'columns' => (int) $number($block['columns'] ?? null, 1, 3, 2), 'boxed' => (bool) ($block['boxed'] ?? false)],
                'table' => ['source' => array_key_exists($block['source'] ?? '', self::SOURCES) ? $block['source'] : 'Task', 'title' => $text($block['title'] ?? '', 200),
                    'show_header' => (bool) ($block['show_header'] ?? false), 'hide_if_empty' => (bool) ($block['hide_if_empty'] ?? false),
                    'borders' => in_array($block['borders'] ?? '', ['lines', 'grid', 'none'], true) ? $block['borders'] : 'lines',
                    'columns' => array_values(array_filter(array_map(fn ($column) => [
                        'heading' => $text($column['heading'] ?? '', 100), 'cell' => $text($column['cell'] ?? '', 500),
                        'align' => $align($column['align'] ?? 'left'), 'width' => (int) $number($column['width'] ?? null, 0, 100, 0),
                    ], array_slice(array_values($block['columns'] ?? []), 0, 10)), fn ($column) => $column['heading'] !== '' || $column['cell'] !== ''))],
                'totals' => ['rows' => $text($block['rows'] ?? ''), 'width' => (int) $number($block['width'] ?? null, 20, 100, 40)],
                'spacer' => ['height' => $number($block['height'] ?? null, 1, 100, 6)],
                default => [],
            };
            $layout['blocks'][] = $clean;
        }

        return $layout;
    }

    /** The layout filled with an invoice's data, as HTML for DomPDF. */
    /** @param bool $screen lay the pages out for a browser preview instead of for DomPDF */
    public function html(array $layout, array $data, ?string $logo, bool $screen = false): string
    {
        $layout = self::clean($layout);
        $page = $layout['page'];
        $fields = $data['fields'];
        $tables = $data['tables'];
        $out = [];
        foreach ($layout['blocks'] as $block) {
            if ($block['hide_without'] && empty($tables[$block['hide_without']])) {
                continue;
            }
            $html = $this->block($block, $fields, $tables, $logo, $layout['logo']['width'], $page);
            if ($html === '') {
                continue;
            }
            $out[] = ($block['new_page'] ? '<div class="page-break"></div>' : '').$html;
        }

        $footer = $this->lines($layout['footer']['text'], $fields);

        return view('exports.invoice-layout', [
            'page' => $page, 'body' => implode("\n", $out), 'footer' => $footer, 'pageNumbers' => $layout['footer']['page_numbers'], 'screen' => $screen,
            'title' => (string) ($fields['InvoiceTitle'] ?? 'Invoice').' '.(string) ($fields['InvoiceNumber'] ?? ''),
        ])->render();
    }

    private function block(array $block, array $fields, array $tables, ?string $logo, float $logoWidth, array $page): string
    {
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return match ($block['type']) {
            'columns' => $this->columns($block, $fields, $logo, $logoWidth),
            'heading' => ($text = $this->lines($block['text'], $fields)) === '' ? '' : sprintf('<div class="heading%s%s" style="font-size:%spt;text-align:%s">%s</div>',
                $block['accent'] ? ' accent' : '', $block['boxed'] ? ' boxed' : '', $block['size'], $block['align'], $text),
            'text' => $this->textBlock($block, $fields),
            'details' => $this->details($block, $fields),
            'table' => $this->table($block, $fields, $tables[$block['source']] ?? []),
            'totals' => $this->totals($block, $fields),
            'divider' => '<hr>',
            'spacer' => '<div style="height:'.$e($block['height']).'mm"></div>',
            'page_break' => '<div class="page-break"></div>',
            default => '',
        };
    }

    private function columns(array $block, array $fields, ?string $logo, float $logoWidth): string
    {
        $cells = '';
        $any = false;
        $width = round(100 / max(1, count($block['columns'])), 2);
        foreach ($block['columns'] as $column) {
            if ($column['content'] === 'logo') {
                $content = $logo ? '<img src="'.$logo.'" style="width:'.$logoWidth.'mm" alt="">' : '';
            } else {
                $content = $this->lines($column['text'], $fields);
            }
            $any = $any || $content !== '';
            $cells .= '<td style="width:'.$width.'%;text-align:'.$column['align'].'">'.$content.'</td>';
        }

        return $any ? '<table class="columns'.($block['border'] ? ' bordered' : '').'"><tr>'.$cells.'</tr></table>' : '';
    }

    private function textBlock(array $block, array $fields): string
    {
        $lines = $this->fillLines($block['text'], $fields);
        if (! $lines) {
            return '';
        }
        $e = fn ($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = implode('<br>', array_map(fn ($line, $index) => $block['bold_first'] && $index === 0 ? '<strong>'.$e($line).'</strong>' : $e($line), $lines, array_keys($lines)));
        $style = 'text-align:'.$block['align'].($block['size'] ? ';font-size:'.$block['size'].'pt' : '').($block['bold'] ? ';font-weight:bold' : '');

        return '<div class="text'.($block['boxed'] ? ' boxed' : '').'" style="'.$style.'">'.$html.'</div>';
    }

    private function details(array $block, array $fields): string
    {
        $pairs = [];
        foreach (preg_split('/\n/', $block['rows']) as $row) {
            [$label, $value] = array_pad(array_map('trim', explode('|', $row, 2)), 2, '');
            if ($label === '' && $value === '') {
                continue;
            }
            $filled = $this->lines($value, $fields);
            if ($value !== '' && $filled === '') {
                continue;
            }
            $pairs[] = '<td class="label">'.$this->lines($label, $fields).'</td><td>'.$filled.'</td>';
        }
        if (! $pairs) {
            return '';
        }
        $rows = '';
        foreach (array_chunk($pairs, $block['columns']) as $chunk) {
            $rows .= '<tr>'.implode('', array_pad($chunk, $block['columns'], '<td></td><td></td>')).'</tr>';
        }

        return '<table class="details'.($block['boxed'] ? ' boxed' : '').'">'.$rows.'</table>';
    }

    private function table(array $block, array $fields, array $rows): string
    {
        if (! $block['columns'] || (! $rows && $block['hide_if_empty'])) {
            return '';
        }
        $html = $block['title'] !== '' ? '<div class="table-title">'.$this->lines($block['title'], $fields).'</div>' : '';
        $html .= '<table class="items borders-'.$block['borders'].'">';
        if ($block['show_header']) {
            $html .= '<thead><tr>';
            foreach ($block['columns'] as $column) {
                $html .= '<th style="text-align:'.$column['align'].($column['width'] ? ';width:'.$column['width'].'%' : '').'">'.$this->lines($column['heading'], $fields).'</th>';
            }
            $html .= '</tr></thead>';
        }
        $html .= '<tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($block['columns'] as $column) {
                $html .= '<td style="text-align:'.$column['align'].($column['width'] ? ';width:'.$column['width'].'%' : '').'">'.$this->lines($column['cell'], $row + $fields).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    private function totals(array $block, array $fields): string
    {
        $rows = [];
        foreach (preg_split('/\n/', $block['rows']) as $row) {
            [$label, $value] = array_pad(array_map('trim', explode('|', $row, 2)), 2, '');
            if ($label === '' && $value === '') {
                continue;
            }
            $filled = $this->lines($value, $fields);
            if ($value !== '' && $filled === '') {
                continue;
            }
            $rows[] = '<tr><td>'.$this->lines($label, $fields).'</td><td class="amount">'.$filled.'</td></tr>';
        }
        if (! $rows) {
            return '';
        }
        $last = array_pop($rows);
        $rows[] = str_replace('<tr>', '<tr class="grand">', $last);

        return '<table class="totals" style="width:'.$block['width'].'%">'.implode('', $rows).'</table>';
    }

    /** Fill a template and return escaped HTML with line breaks. */
    public function lines(string $template, array $values): string
    {
        return implode('<br>', array_map(fn ($line) => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $this->fillLines($template, $values)));
    }

    /**
     * Fill each line of a template. A line that uses fields and has none with a value is left out, so
     * "ABN: {ClientABN}" disappears for a client without an ABN.
     *
     * @return list<string>
     */
    public function fillLines(string $template, array $values): array
    {
        $out = [];
        foreach (preg_split('/\n/', $template) as $line) {
            $used = 0;
            $filled = 0;
            $text = preg_replace_callback('/\{([A-Za-z][A-Za-z0-9 _]*?)(?::([^{}]+))?\}/', function ($match) use ($values, &$used, &$filled) {
                $used++;
                $value = $values[$match[1]] ?? null;
                $value = $value instanceof DateTimeInterface ? $value->format(($match[2] ?? '') !== '' ? $match[2] : 'j F Y') : (string) ($value ?? '');
                if (trim($value) !== '') {
                    $filled++;
                }

                return $value;
            }, $line);
            if ($used > 0 && $filled === 0) {
                continue;
            }
            // Multi-line values such as addresses become separate lines.
            foreach (preg_split('/\R/u', $text) as $part) {
                $out[] = $part;
            }
        }

        // Leading and trailing blank lines add nothing.
        while ($out && trim($out[0]) === '') {
            array_shift($out);
        }
        while ($out && trim(end($out)) === '') {
            array_pop($out);
        }

        return $out;
    }
}
