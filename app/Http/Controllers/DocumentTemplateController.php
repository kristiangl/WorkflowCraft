<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Services\Templates\DocxMerge;
use App\Services\Templates\InvoiceTemplateData;
use App\Services\Templates\WordToPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DocumentTemplateController extends Controller
{
    public function index(Request $request, WordToPdf $pdf)
    {
        $this->authorizeAdmin($request);
        $templates = DocumentTemplate::all()->keyBy('kind');
        $invoiceWord = $templates->get('invoice')?->docx_path;

        return view('templates.index', [
            'templates' => $templates,
            'kinds' => DocumentTemplate::KINDS,
            'organisation' => Organisation::current(),
            'catalogue' => InvoiceTemplateData::catalogue(),
            'invoiceWord' => $invoiceWord && Storage::disk('local')->exists($invoiceWord) ? $this->check(Storage::disk('local')->path($invoiceWord)) : null,
            'canPdf' => $pdf->binary() !== null,
            'latestInvoice' => Invoice::latest('id')->first(),
        ]);
    }

    public function update(Request $request, string $kind)
    {
        $this->authorizeAdmin($request);
        abort_unless(array_key_exists($kind, DocumentTemplate::KINDS), 404);

        $data = $request->validate([
            'title' => 'nullable|string|max:160',
            'footer' => 'nullable|string|max:2000',
            'colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
        ]);
        $data['colour'] = strtoupper(substr($data['colour'], 1));
        DocumentTemplate::updateOrCreate(['kind' => $kind], $data);

        return redirect()->route('templates.index')->with('notice', 'Document template saved.');
    }

    public function upload(Request $request)
    {
        $this->authorizeAdmin($request);
        $request->validate(['template' => 'required|file|max:10240|extensions:docx']);
        $upload = $request->file('template');
        try {
            $report = $this->check($upload->getPathname());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['template' => $exception->getMessage()]);
        }

        $path = $upload->storeAs('document-templates/'.Organisation::currentId(), 'invoice-'.Str::random(12).'.docx', 'local');
        $template = DocumentTemplate::firstOrNew(['kind' => 'invoice']);
        $template->colour ??= '101C2D';
        $previous = $template->docx_path;
        $template->docx_path = $path;
        $template->save();
        if ($previous && $previous !== $path) {
            Storage::disk('local')->delete($previous);
        }

        $notice = 'Word template saved with '.count($report['fields']).' fields'.($report['regions'] ? ' and '.implode(', ', $report['regions']).' rows' : '').'.';
        if ($report['unknown']) {
            $notice .= ' Not recognised, so they will print empty: '.implode(', ', $report['unknown']).'.';
        }

        return redirect()->route('templates.index')->with('notice', $notice);
    }

    public function download(Request $request)
    {
        $this->authorizeAdmin($request);
        $path = DocumentTemplate::where('kind', 'invoice')->value('docx_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'invoice-template.docx', ['Cache-Control' => 'no-store, private']);
    }

    public function remove(Request $request)
    {
        $this->authorizeAdmin($request);
        $template = DocumentTemplate::where('kind', 'invoice')->first();
        if ($template?->docx_path) {
            Storage::disk('local')->delete($template->docx_path);
            $template->update(['docx_path' => null]);
        }

        return redirect()->route('templates.index')->with('notice', 'Word template removed. Invoices use the built-in layout.');
    }

    /** @return array{fields: list<string>, regions: list<string>, unknown: list<string>} */
    private function check(string $path): array
    {
        $found = app(DocxMerge::class)->inspect($path);
        $known = [];
        foreach (InvoiceTemplateData::catalogue() as $group => $fields) {
            $region = preg_match('/TableStart:(\w+)/', $group, $match) ? $match[1] : null;
            foreach (array_keys($fields) as $field) {
                $known[$region ? $region.':'.$field : $field] = true;
            }
        }
        $unknown = array_values(array_filter($found['fields'], fn ($field) => ! isset($known[$field])
            && ! preg_match('/^(ClientCustom|JobCustom) /', $field)
            && ! collect($found['regions'])->contains(fn ($region) => isset($known[$region.':'.$field]))));
        $unknownRegions = array_values(array_filter($found['regions'], fn ($region) => ! in_array($region, ['Task', 'Time', 'Cost', 'Item', 'Payment'], true)));

        return $found + ['unknown' => array_merge($unknown, array_map(fn ($region) => 'TableStart:'.$region, $unknownRegions))];
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
    }
}
