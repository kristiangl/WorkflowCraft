@extends('layout')
@section('title', 'Clients')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Clients</h1><p>Contact details, addresses, jobs and invoices for each client.</p></div></div>
<section class="panel padded">
    <form method="get" class="actions">
        <label><span class="sr-only">Search clients</span><input type="search" name="search" value="{{ $search }}" placeholder="Search by name, email or contact"></label>
        <button class="button subdued">Search</button>
    </form>
    @forelse($clients as $client)
        <div class="task-entry task-heading">
            <div><a class="text-link" href="{{ route('clients.show', $client) }}">{{ $client->name }}</a>
                <p>{{ implode(' · ', array_filter([$client->email, $client->phone])) ?: 'No contact details' }}</p></div>
            <span class="badge neutral">{{ $client->jobs_count }} {{ Str::plural('job', $client->jobs_count) }}</span>
        </div>
    @empty
        <p>{{ $search === '' ? 'No clients yet. Clients are added with jobs or by importing from WorkflowMax.' : 'No clients match that search.' }}</p>
    @endforelse
    {{ $clients->links('pagination') }}
</section>
@endsection
