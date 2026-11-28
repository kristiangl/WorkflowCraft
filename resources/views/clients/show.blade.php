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
        @foreach($client->addresses as $address)
            <div><dt>{{ ucfirst($address->type) }} address</dt><dd>{{ $address->formatted() ?: '—' }}</dd></div>
        @endforeach
    </dl>
</section>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Contacts</h2>
        @forelse($client->contacts as $contact)
            <div class="task-entry">
                <strong>{{ $contact->name }}</strong>@if($contact->position) <span class="badge neutral">{{ $contact->position }}</span>@endif
                <p>{{ implode(' · ', array_filter([$contact->email, $contact->phone, $contact->mobile])) ?: 'No contact details' }}</p>
            </div>
        @empty
            <p>No contacts recorded.</p>
        @endforelse
    </section>
    @include('partials.imported-details', ['record' => $client])
</div>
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
