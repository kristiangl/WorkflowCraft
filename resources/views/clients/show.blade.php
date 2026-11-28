@extends('layout')
@section('title', $client->name)
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('clients.index') }}">← All clients</a>
<div class="page-heading"><div><h1>{{ $client->name }}</h1>
    <p>{{ implode(' · ', array_filter([$client->email, $client->phone, $client->website])) }}</p></div></div>
<section class="panel details" aria-label="Client details">
    <dl>
        <div><dt>ABN</dt><dd>{{ $client->abn ?? '—' }}</dd></div>
        @if($client->acn)<div><dt>ACN</dt><dd>{{ $client->acn }}</dd></div>@endif
        <div><dt>Jobs</dt><dd>{{ $client->jobs->count() }}</dd></div>
    </dl>
    <details class="task-entry" @if($errors->any()) open @endif>
        <summary>Edit client details</summary>
        <form class="form-stack" method="post" action="{{ route('clients.update', $client) }}">
            @csrf @method('PUT')
            @include('clients.fields', ['client' => $client])
            <div><button class="button primary">Save client</button></div>
        </form>
    </details>
</section>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Contacts</h2>
        @forelse($client->contacts as $contact)
            <details class="task-entry">
                <summary><strong>{{ $contact->name }}</strong>@if($contact->position) <span class="badge neutral">{{ $contact->position }}</span>@endif
                    <p>{{ implode(' · ', array_filter([$contact->email, $contact->phone, $contact->mobile])) ?: 'No contact details' }}</p></summary>
                <form class="form-stack" method="post" action="{{ route('clients.contacts.update', [$client, $contact]) }}">
                    @csrf @method('PUT')
                    @include('clients.contact-fields', ['contact' => $contact])
                    <div><button class="button subdued">Save contact</button></div>
                </form>
                <form method="post" action="{{ route('clients.contacts.delete', [$client, $contact]) }}" onsubmit="return confirm('Remove this contact?')">
                    @csrf @method('DELETE')<button class="button subdued">Remove contact</button>
                </form>
            </details>
        @empty
            <p>No contacts recorded.</p>
        @endforelse
        <details class="task-entry">
            <summary>Add a contact</summary>
            <form class="form-stack" method="post" action="{{ route('clients.contacts.store', $client) }}">
                @csrf
                @include('clients.contact-fields', ['contact' => null])
                <div><button class="button primary">Add contact</button></div>
            </form>
        </details>
    </section>
    <section class="panel padded">
        <h2>Addresses</h2>
        @forelse($client->addresses as $address)
            <details class="task-entry">
                <summary><strong>{{ ucfirst($address->type) }}</strong><p>{{ $address->formatted() ?: '—' }}</p></summary>
                <form class="form-stack" method="post" action="{{ route('clients.addresses.update', [$client, $address]) }}">
                    @csrf @method('PUT')
                    @include('clients.address-fields', ['address' => $address])
                    <div><button class="button subdued">Save address</button></div>
                </form>
                <form method="post" action="{{ route('clients.addresses.delete', [$client, $address]) }}" onsubmit="return confirm('Remove this address?')">
                    @csrf @method('DELETE')<button class="button subdued">Remove address</button>
                </form>
            </details>
        @empty
            <p>No addresses recorded.</p>
        @endforelse
        <details class="task-entry">
            <summary>Add an address</summary>
            <form class="form-stack" method="post" action="{{ route('clients.addresses.store', $client) }}">
                @csrf
                @include('clients.address-fields', ['address' => null])
                <div><button class="button primary">Add address</button></div>
            </form>
        </details>
    </section>
</div>
@include('partials.imported-details', ['record' => $client])
<section class="panel">
    <div class="panel-heading"><h2>Jobs</h2></div>
    <div class="table-wrap"><table><thead><tr><th scope="col">Job</th><th scope="col">Name</th><th scope="col">State</th></tr></thead><tbody>
    @forelse($client->jobs as $job)
        <tr><td><a class="text-link" href="{{ route('jobs.show', $job) }}">{{ $job->job_number }}</a></td><td>{{ $job->name }}</td><td>{{ Str::headline($job->state) }}</td></tr>
    @empty
        <tr><td colspan="3">No jobs yet.</td></tr>
    @endforelse
    </tbody></table></div>
</section>
<section class="panel">
    <div class="panel-heading"><h2>Invoices</h2></div>
    @include('invoices.table', ['invoices' => $invoices])
</section>
@endsection
