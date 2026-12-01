@extends('layout')
@section('title', 'Organisations')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>My account</h1><p>Choose which organisation to open with this account.</p></div>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="button subdued">Sign out</button></form>
</div>
@include('partials.account-tabs')
<div class="detail-grid">
    <section class="panel padded">
        <h2>Your workspaces</h2>
        @foreach($memberships as $membership)
            <div class="task-entry">
                <div class="task-heading">
                    <div>
                        <strong>{{ $membership->organisation->name ?? 'Default organisation' }}</strong>
                        <span class="badge neutral">{{ ucfirst($membership->role) }}</span>
                    </div>
                    @if(!$membership->accepted_at)
                        <form method="post" action="{{ route('organisations.accept', $membership) }}">
                            @csrf<button class="button primary">Accept invitation</button>
                        </form>
                    @elseif($membership->suspended_at)
                        <span class="badge neutral">Access suspended</span>
                    @elseif($membership->organisation_id === \App\Models\Organisation::currentId())
                        <span class="badge green">Current workspace</span>
                    @else
                        <form method="post" action="{{ route('organisations.switch', $membership->organisation) }}">
                            @csrf<button class="button subdued">Switch →</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </section>
    @if(auth()->user()->organisationRole() === 'admin')
        <section class="panel padded" id="new-organisation">
            <h2>New organisation</h2>
            <form method="post" action="{{ route('organisations.create') }}" class="form-stack">
                @csrf
                <label>Organisation name <input name="name" value="{{ old('name') }}" maxlength="255" required></label>
                <div><button class="button primary">Create organisation</button></div>
            </form>
        </section>
    @endif
</div>
@endsection
