<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientAddress;
use App\Models\ClientContact;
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
        $invoices = Invoice::whereIn('work_job_id', $client->jobs->pluck('id'))->with('items', 'payments', 'job')
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(15);

        return view('clients.show', compact('client', 'invoices'));
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $client = Client::create($this->clientData($request, new Client));

        return redirect()->route('clients.show', $client)->with('notice', 'Client created.');
    }

    public function update(Request $request, Client $client)
    {
        $this->authorizeManagement($request);
        $client->update($this->clientData($request, $client));

        return redirect()->route('clients.show', $client)->with('notice', 'Client details saved.');
    }

    public function saveContact(Request $request, Client $client, ?ClientContact $contact = null)
    {
        $this->authorizeManagement($request);
        abort_if($contact && $contact->client_id !== $client->id, 404);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'position' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:100',
            'mobile' => 'nullable|string|max:100',
        ]);
        $contact ? $contact->update($data) : $client->contacts()->create($data);

        return redirect()->route('clients.show', $client)->with('notice', 'Contact saved.');
    }

    public function deleteContact(Request $request, Client $client, ClientContact $contact)
    {
        $this->authorizeManagement($request);
        abort_unless($contact->client_id === $client->id, 404);
        $contact->delete();

        return redirect()->route('clients.show', $client)->with('notice', 'Contact removed.');
    }

    public function saveAddress(Request $request, Client $client, ?ClientAddress $address = null)
    {
        $this->authorizeManagement($request);
        abort_if($address && $address->client_id !== $client->id, 404);
        $data = $request->validate([
            'type' => 'required|in:postal,physical',
            'line1' => 'required|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:100',
            'postcode' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
        ]);
        $address ? $address->update($data) : $client->addresses()->create($data);

        return redirect()->route('clients.show', $client)->with('notice', 'Address saved.');
    }

    public function deleteAddress(Request $request, Client $client, ClientAddress $address)
    {
        $this->authorizeManagement($request);
        abort_unless($address->client_id === $client->id, 404);
        $address->delete();

        return redirect()->route('clients.show', $client)->with('notice', 'Address removed.');
    }

    private function clientData(Request $request, Client $client): array
    {
        $request->merge([
            'abn' => preg_replace('/\s+/', '', (string) $request->input('abn')) ?: null,
            'acn' => preg_replace('/\s+/', '', (string) $request->input('acn')) ?: null,
        ]);

        return $request->validate([
            // Case-insensitive, matching how jobs and the WorkflowMax import find clients by name.
            'name' => ['required', 'string', 'max:255', fn ($attribute, $value, $fail) => Client::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($value))])
                ->when($client->exists, fn ($query) => $query->whereKeyNot($client->id))->exists() ? $fail('A client with that name already exists.') : null],
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:255',
            'abn' => ['nullable', 'digits:11', fn ($attribute, $value, $fail) => OrganisationController::validAbn($value) ? null : $fail('Enter a valid 11-digit ABN.')],
            'acn' => 'nullable|digits:9',
        ]);
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
