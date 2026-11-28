<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManagement($request);
        $search = trim((string) ($request->validate(['search' => 'nullable|string|max:100'])['search'] ?? ''));
        $clients = Client::withCount('jobs')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")->orWhereHas('contacts', fn ($contact) => $contact->where('name', 'like', "%{$search}%"))))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('clients.index', compact('clients', 'search'));
    }

    public function show(Request $request, Client $client)
    {
        $this->authorizeManagement($request);
        $client->load(['contacts', 'addresses', 'customFieldValues', 'jobs' => fn ($query) => $query->orderByDesc('job_number')]);
        $invoices = Invoice::whereIn('work_job_id', $client->jobs->pluck('id'))->with('items', 'payments')
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(15);

        return view('clients.show', compact('client', 'invoices'));
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
