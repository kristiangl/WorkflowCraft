<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Http\Controllers\InvoiceLayoutController;
use App\Services\Templates\DocxMerge;
use App\Services\Templates\InvoiceLayout;
use App\Services\Templates\InvoiceTemplateData;
use App\Services\Templates\WordToPdf;
use App\Services\Updates\ReleaseSwap;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

/** The client-facing invoice as a PDF or Word document. */
class InvoiceDocument
{
    /** @param bool $inline show a PDF in the browser instead of downloading it */
    public function download(Invoice $invoice, string $format, bool $inline = false)
    {
        $disposition = fn (string $name) => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"';
        $template = DocumentTemplate::where('kind', 'invoice')->first();
        $choice = Organisation::option('invoice_pdf_layout');

        // PDFs use the layout designed in WorkflowCraft when it is the chosen one.
        if ($format === 'pdf' && $choice === 'designed' && $template?->layout) {
            $html = app(InvoiceLayout::class)->html($template->layout, app(InvoiceTemplateData::class)->build($invoice), InvoiceLayoutController::logoDataUri($template));

            return Pdf::loadHTML($html)->setOption(['isRemoteEnabled' => false])
                ->{$inline ? 'stream' : 'download'}($invoice->number().'.pdf')->header('Cache-Control', 'no-store, private');
        }

        // An uploaded Word template drives the Word download, and the PDF too when it is chosen and LibreOffice is available.
        $word = $template?->docx_path;
        if ($word && Storage::disk('local')->exists($word) && ($format !== 'pdf' || $choice === 'word')) {
            $folder = storage_path('app/private/tmp/'.Str::random(16));
            mkdir($folder, 0700, true);
            $docx = $folder.'/'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $invoice->number()).'.docx';
            $merge = app(InvoiceTemplateData::class)->build($invoice);
            app(DocxMerge::class)->render(Storage::disk('local')->path($word), $merge['fields'], $merge['tables'], $docx);
            try {
                $file = $format === 'pdf' ? app(WordToPdf::class)->convert($docx) : $docx;
                $contents = $file ? file_get_contents($file) : false;
            } finally {
                ReleaseSwap::delete($folder);
            }
            if ($contents !== false) {
                return response($contents, 200, [
                    'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'Content-Disposition' => $disposition(basename($file)),
                    'Cache-Control' => 'no-store, private',
                ]);
            }
        }

        $data = $this->data($invoice);

        if ($format === 'pdf') {
            return Pdf::loadView('exports.invoice', $data)->setOption(['isRemoteEnabled' => false])
                ->{$inline ? 'stream' : 'download'}($invoice->number().'.pdf')->header('Cache-Control', 'no-store, private');
        }

        return response()->streamDownload(fn () => $this->word($data), $invoice->number().'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * The invoice as a web page laid out like the PDF, for browsers that cannot show PDFs. A Word template can only
     * be seen by downloading it, so that choice gets a page with the download links.
     */
    public function preview(Invoice $invoice)
    {
        $template = DocumentTemplate::where('kind', 'invoice')->first();
        $choice = Organisation::option('invoice_pdf_layout');
        if ($choice === 'designed' && $template?->layout) {
            $html = app(InvoiceLayout::class)->html($template->layout, app(InvoiceTemplateData::class)->build($invoice), InvoiceLayoutController::logoDataUri($template), true);
        } elseif ($choice === 'word' && $template?->docx_path && Storage::disk('local')->exists($template->docx_path) && app(WordToPdf::class)->binary()) {
            $html = view('exports.word-preview', ['invoice' => $invoice])->render();
        } else {
            $html = view('exports.invoice', $this->data($invoice) + ['screen' => true])->render();
        }

        return self::page($html);
    }

    /** A document preview for a same-site frame: no outside requests, nothing that can submit or navigate the app. */
    public static function page(string $html)
    {
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
    }

    public function data(Invoice $invoice): array
    {
        $invoice->loadMissing('items', 'payments', 'job.client.addresses', 'job.contact');
        $template = DocumentTemplate::where('kind', 'invoice')->first();
        $client = $invoice->job?->client;
        $address = $client?->addresses->firstWhere('type', 'postal') ?? $client?->addresses->firstWhere('type', 'physical');
        $totals = $invoice->totals();
        $paid = (int) $invoice->payments->sum('amount_cents');
        $tags = ['{title}' => $invoice->title(), '{organisation}' => $invoice->organisation_name, '{reference}' => $invoice->number()];

        return [
            'invoice' => $invoice,
            'title' => strtr($template?->title ?: $invoice->title(), $tags),
            'colour' => $template?->colour ?? '101C2D',
            'footer' => strtr($template?->footer ?? '', $tags),
            'abn' => self::formatAbn($invoice->organisation_abn),
            'clientAbn' => self::formatAbn($client?->abn),
            'billTo' => array_values(array_filter([
                $invoice->client_name,
                $invoice->job?->contact ? 'Attention: '.$invoice->job->contact->name : null,
                $address?->formatted(),
            ])),
            'meta' => array_filter([
                'Invoice number' => $invoice->number(),
                'Invoice date' => $invoice->invoice_date->format('j F Y'),
                'Due date' => $invoice->due_date->format('j F Y'),
                'Job' => $invoice->job ? $invoice->job->job_number.' · '.$invoice->job->name : null,
                'Your reference' => $invoice->job?->client_order_number,
            ]),
            'status' => match ($invoice->status) {
                'draft' => 'Draft',
                'void' => 'Void',
                'paid' => 'Paid',
                default => null,
            },
            'totals' => $totals,
            'paid' => $paid,
            'balance' => $invoice->status === 'void' ? 0 : $totals['total'] - $paid,
            'paymentInstructions' => Organisation::current()->payment_instructions,
            'paymentHeading' => Organisation::option('payment_advice_heading') ?: 'How to pay',
        ];
    }

    public static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2);
    }

    public static function formatAbn(?string $abn): ?string
    {
        return $abn && strlen($abn) === 11 ? substr($abn, 0, 2).' '.trim(chunk_split(substr($abn, 2), 3, ' ')) : $abn;
    }

    private function word(array $data): void
    {
        Settings::setOutputEscapingEnabled(true);
        $invoice = $data['invoice'];
        $document = new PhpWord;
        $document->setDefaultFontName('Arial');
        $document->setDefaultFontSize(10);
        $section = $document->addSection();
        $section->addText($invoice->organisation_name, ['bold' => true, 'size' => 14]);
        foreach (array_filter([$data['abn'] ? 'ABN '.$data['abn'] : null, $invoice->organisation_address]) as $line) {
            foreach (preg_split('/\R/u', $line) as $part) {
                $section->addText($part);
            }
        }
        $section->addTextBreak();
        $section->addText(mb_strtoupper($data['title']).($data['status'] ? ' · '.mb_strtoupper($data['status']) : ''), ['bold' => true, 'size' => 20, 'color' => $data['colour']]);

        $header = $section->addTable(['cellMargin' => 40]);
        $header->addRow();
        $left = $header->addCell(4800);
        $left->addText('Bill to', ['bold' => true, 'color' => '667085']);
        foreach ($data['billTo'] as $line) {
            $left->addText($line);
        }
        if ($data['clientAbn']) {
            $left->addText('ABN '.$data['clientAbn']);
        }
        $right = $header->addCell(4800);
        foreach ($data['meta'] as $label => $value) {
            $right->addText($label.': '.$value);
        }
        if ($invoice->description) {
            $section->addTextBreak();
            foreach (preg_split('/\R/u', $invoice->description) as $line) {
                $section->addText($line);
            }
        }
        $section->addTextBreak();

        $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'DEE7EB', 'cellMargin' => 70]);
        $table->addRow(null, ['tblHeader' => true]);
        foreach (['Description' => 6200, 'GST' => 1100, 'Amount' => 2000] as $heading => $width) {
            $table->addCell($width, ['bgColor' => $data['colour']])->addText($heading, ['bold' => true, 'color' => 'FFFFFF']);
        }
        foreach ($invoice->items as $item) {
            $table->addRow();
            $table->addCell(6200)->addText($item->description);
            $table->addCell(1100)->addText($item->gst_rate ? $item->gst_rate.'%' : 'GST free');
            $table->addCell(2000)->addText(self::money($item->amount_cents), [], ['alignment' => 'right']);
        }
        $rows = ['Subtotal (ex GST)' => $data['totals']['subtotal'], 'GST' => $data['totals']['gst'], 'Total (AUD)' => $data['totals']['total']];
        if ($data['paid']) {
            $rows['Paid'] = -$data['paid'];
        }
        if ($invoice->status !== 'void') {
            $rows['Balance due'] = $data['balance'];
        }
        foreach ($rows as $label => $cents) {
            $table->addRow();
            $table->addCell(6200);
            $table->addCell(1100)->addText($label, ['bold' => true]);
            $table->addCell(2000)->addText(self::money($cents), ['bold' => true], ['alignment' => 'right']);
        }
        if ($data['paymentInstructions'] && $invoice->status !== 'void') {
            $section->addTextBreak();
            $section->addText($data['paymentHeading'], ['bold' => true]);
            foreach (preg_split('/\R/u', $data['paymentInstructions']) as $line) {
                $section->addText($line);
            }
        }
        if ($data['footer'] !== '') {
            $section->addTextBreak();
            foreach (preg_split('/\R/u', $data['footer']) as $line) {
                $section->addText($line, ['color' => '667085']);
            }
        }

        IOFactory::createWriter($document, 'Word2007')->save('php://output');
    }
}
