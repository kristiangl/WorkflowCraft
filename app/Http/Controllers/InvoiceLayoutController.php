<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Services\Templates\InvoiceLayout;
use App\Services\Templates\InvoiceTemplateData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The in-app invoice layout builder. */
class InvoiceLayoutController extends Controller
{
    public function edit(Request $request)
    {
        $this->authorizeAdmin($request);
        $template = $this->template();

        return view('templates.layout', [
            'layout' => InvoiceLayout::clean($template->layout ?? InvoiceLayout::defaults()),
            'hasLogo' => $template->logo_path && Storage::disk('local')->exists($template->logo_path),
            'invoices' => Invoice::latest('id')->limit(25)->get(),
            'catalogue' => InvoiceTemplateData::catalogue(),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeAdmin($request);
        $template = $this->template();
        $template->layout = InvoiceLayout::clean((array) $request->input('layout', []));
        $template->save();

        return redirect()->route('templates.layout.edit')->with('notice', 'Invoice layout saved.');
    }

    /** Render the submitted (unsaved) layout with a chosen invoice, shown in the builder's preview frame. */
    public function preview(Request $request, InvoiceTemplateData $data, InvoiceLayout $layout)
    {
        $this->authorizeAdmin($request);
        $invoice = Invoice::find($request->integer('invoice')) ?? Invoice::latest('id')->first();
        if (! $invoice) {
            return \App\Services\InvoiceDocument::page('<p style="font-family:sans-serif;padding:20px">Create or import an invoice to preview the layout.</p>');
        }
        $design = $request->has('layout') ? (array) $request->input('layout') : ($this->template()->layout ?? InvoiceLayout::defaults());
        // The preview pane shows a web page; "Download PDF" makes the real PDF from the same unsaved layout.
        $pdf = $request->input('format') === 'pdf';
        $html = $layout->html($design, $data->build($invoice), self::logoDataUri($this->template()), ! $pdf);
        if (! $pdf) {
            return \App\Services\InvoiceDocument::page($html);
        }

        return Pdf::loadHTML($html)->setOption(['isRemoteEnabled' => false])->download('layout-preview.pdf')
            ->header('Cache-Control', 'no-store, private');
    }

    public function preset(Request $request)
    {
        $this->authorizeAdmin($request);
        $name = $request->validate(['preset' => 'required|in:letterhead,simple'])['preset'];
        $template = $this->template();
        $current = InvoiceLayout::clean($template->layout ?? InvoiceLayout::defaults());
        $template->layout = InvoiceLayout::clean(['blocks' => InvoiceLayout::preset($name)['blocks']] + $current);
        $template->save();

        return redirect()->route('templates.layout.edit')->with('notice', 'Layout reset to the '.($name === 'simple' ? 'simple' : 'letterhead').' starting point.');
    }

    public function logo(Request $request)
    {
        $this->authorizeAdmin($request);
        $request->validate(['logo' => 'required|file|max:2048|mimes:png,jpg,jpeg|dimensions:max_width=4000,max_height=4000']);
        $template = $this->template();
        $previous = $template->logo_path;
        $template->logo_path = $request->file('logo')->storeAs('document-templates/'.\App\Models\Organisation::currentId(),
            'logo-'.Str::random(12).'.'.$request->file('logo')->extension(), 'local');
        $template->save();
        if ($previous) {
            Storage::disk('local')->delete($previous);
        }

        return redirect()->route('templates.layout.edit')->with('notice', 'Logo saved.');
    }

    public function removeLogo(Request $request)
    {
        $this->authorizeAdmin($request);
        $template = $this->template();
        if ($template->logo_path) {
            Storage::disk('local')->delete($template->logo_path);
            $template->update(['logo_path' => null]);
        }

        return redirect()->route('templates.layout.edit')->with('notice', 'Logo removed.');
    }

    /** The logo as a data URI, so the PDF engine never fetches files or URLs. */
    public static function logoDataUri(?DocumentTemplate $template): ?string
    {
        $path = $template?->logo_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    private function template(): DocumentTemplate
    {
        $template = DocumentTemplate::firstOrNew(['kind' => 'invoice']);
        $template->colour ??= '101C2D';

        return $template;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
    }
}
