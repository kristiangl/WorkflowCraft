@extends('layout')
@section('title', 'Organisation setup')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div>
    <p class="setup-step">{{ $organisation->name === null ? 'Step 1 of 3' : 'Step 2 of 3' }}</p>
    <h1>{{ $organisation->name ?? 'Create your organisation' }}</h1>
    <p>{{ $organisation->name === null ? 'Give this installation an organisation name.' : 'Add people who need access to this workspace.' }}</p>
</div>
@if($organisation->name !== null)<a class="button primary" href="{{ route('setup.import-page') }}">Continue to import →</a>@endif
</div>
@if($organisation->name === null)
    <section class="panel padded form-panel">
        <form class="form-stack" method="post" action="{{ route('setup.name') }}">
            @csrf
            <label>Organisation name <input name="organisation" value="{{ old('organisation') }}" maxlength="255" required></label>
            <div><button class="button primary">Create organisation →</button></div>
        </form>
    </section>
@else
    <div class="detail-grid">
        <section class="panel padded">
            <h2>Organisation users</h2>
            @foreach($users as $person)
                <div class="setup-user"><strong>{{ $person->name }}</strong><span>{{ $person->email }}</span><span class="badge neutral">{{ ucfirst($person->role) }}</span></div>
            @endforeach
            {{ $users->links('pagination') }}
        </section>
        <section class="panel padded">
            <h2>Add a user</h2>
            <form class="form-stack" method="post" action="{{ route('setup.users') }}">
                @csrf
                @include('setup.account-fields')
                <label>Role <select name="role"><option value="staff">Staff</option><option value="manager" @selected(old('role') === 'manager')>Manager</option></select></label>
                <div><button class="button primary">Create user</button></div>
            </form>
        </section>
    </div>
@endif
@endsection
