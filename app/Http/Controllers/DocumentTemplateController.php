<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\Organisation;
use Illuminate\Http\Request;

class DocumentTemplateController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);

        return view('templates.index', [
            'templates' => DocumentTemplate::all()->keyBy('kind'),
            'kinds' => DocumentTemplate::KINDS,
            'organisation' => Organisation::current(),
        ]);
    }

    public function update(Request $request, string $kind)
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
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
}
