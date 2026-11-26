<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

class TableExport
{
    public function download(string $format, string $filename, string $title, array $headings, array $rows, array $details = [])
    {
        if ($format === 'pdf') {
            return Pdf::loadView('exports.table', compact('title', 'headings', 'rows', 'details'))
                ->setOption(['isRemoteEnabled' => false])->download($filename.'.pdf')->header('Cache-Control', 'no-store, private');
        }

        if ($format === 'docx') {
            return response()->streamDownload(function () use ($title, $headings, $rows, $details) {
                Settings::setOutputEscapingEnabled(true);
                $document = new PhpWord;
                $section = $document->addSection();
                $section->addTitle($title, 1);
                foreach ($details as $detail) {
                    $section->addText($detail);
                }
                $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'DEE7EB', 'cellMargin' => 65]);
                $table->addRow(null, ['tblHeader' => true]);
                foreach ($headings as $heading) {
                    $table->addCell()->addText($heading, ['bold' => true]);
                }
                foreach ($rows as $row) {
                    $table->addRow();
                    foreach ($row as $value) {
                        $table->addCell()->addText((string) $value);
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
