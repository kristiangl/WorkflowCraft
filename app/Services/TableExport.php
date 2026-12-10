<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\Organisation;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

class TableExport
{
    public function download(string $format, string $filename, string $title, array $headings, array $rows, array $details = [], string $kind = 'report')
    {
        $template = $format === 'csv' ? null : DocumentTemplate::where('kind', $kind)->first();
        $colour = $template?->colour ?? '101C2D';
        $footer = '';
        if ($template) {
            $tags = [
                '{title}' => $title,
                '{organisation}' => Organisation::current()->name ?? 'WorkflowCraft',
                '{reference}' => $filename,
            ];
            $footer = strtr($template->footer ?? '', $tags);
            $title = strtr($template->title ?? $title, $tags);
        }

        $wide = count($headings) > 10;

        if ($format === 'pdf') {
            return Pdf::loadView('exports.table', compact('title', 'headings', 'rows', 'details', 'colour', 'footer', 'wide'))
                ->setPaper('a4', $wide ? 'landscape' : 'portrait')->setOption(['isRemoteEnabled' => false])->download($filename.'.pdf')->header('Cache-Control', 'no-store, private');
        }

        if ($format === 'docx') {
            return response()->streamDownload(function () use ($title, $headings, $rows, $details, $colour, $footer, $wide) {
                Settings::setOutputEscapingEnabled(true);
                $document = new PhpWord;
                $document->addTitleStyle(1, ['color' => $colour, 'bold' => true, 'size' => 20]);
                $section = $document->addSection($wide ? ['orientation' => 'landscape'] : []);
                $cellText = $wide ? ['size' => 8] : [];
                $section->addTitle($title, 1);
                foreach ($details as $detail) {
                    $section->addText($detail);
                }
                $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'DEE7EB', 'cellMargin' => 65]);
                $table->addRow(null, ['tblHeader' => true]);
                foreach ($headings as $heading) {
                    $table->addCell(null, ['bgColor' => $colour])->addText($heading, ['bold' => true, 'color' => 'FFFFFF'] + $cellText);
                }
                foreach ($rows as $row) {
                    $table->addRow();
                    foreach ($row as $value) {
                        $table->addCell()->addText((string) $value, $cellText);
                    }
                }
                if ($footer !== '') {
                    $section->addTextBreak();
                    foreach (preg_split('/\R/u', $footer) as $line) {
                        $section->addText($line);
                    }
                }

                IOFactory::createWriter($document, 'Word2007')->save('php://output');
            }, $filename.'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Cache-Control' => 'no-store, private']);
        }

        return response()->streamDownload(function () use ($headings, $rows) {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safeCsvCell(...), $row), escape: '');
            }
            fclose($output);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store, private']);
    }

    private function safeCsvCell(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^(?:[\t\r\n]|\s*[=+\-@])/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
