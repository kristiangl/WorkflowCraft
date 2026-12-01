<!doctype html>
<html lang="en-AU">
<meta charset="utf-8">
<title>{{ $invoice->number() }}</title>
<style>body { margin: 0; padding: 28px; font: 14px/1.5 system-ui, sans-serif; color: #162438; background: #f4f6f8; } a { color: #125545; font-weight: 600; }</style>
<p>Invoice PDFs for this organisation are made from the uploaded Word template, which can’t be shown here.</p>
<p><a href="{{ route('invoices.export', [$invoice, 'pdf']) }}" target="_top">Download the PDF</a> · <a href="{{ route('invoices.export', [$invoice, 'docx']) }}" target="_top">Download the Word document</a></p>
</html>
