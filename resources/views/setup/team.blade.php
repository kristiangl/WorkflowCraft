@extends('layout')
@section('title', $organisation->name === null ? 'Organisation setup' : 'Organisation')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div>
    @if($organisation->name === null)<p class="setup-step">Step 1 of 3</p>@endif
    <h1>{{ $organisation->name === null ? 'Create your organisation' : 'Settings' }}</h1>
    <p>{{ $organisation->name === null ? 'Give this installation an organisation name.' : 'People with access to '.$organisation->name.', their roles and pay rates.' }}</p>
</div>
@if($organisation->name !== null)
    <div class="actions">
        <a class="button subdued" href="{{ route('organisations.index') }}">⇄ Switch organisation</a>
        <a class="button subdued" href="{{ route('organisations.index') }}#new-organisation">＋ New organisation</a>
    </div>
@endif
</div>
@if($organisation->name !== null)@include('partials.settings-tabs')@endif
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
            @foreach($memberships as $membership)
                @php($person = $membership->user)
                <details class="task-entry">
                    <summary><strong>{{ $membership->accepted_at ? $person->name : $person->email }}</strong> <span class="badge neutral">{{ $membership->accepted_at ? ucfirst($membership->role) : 'Invited' }}</span>@if($membership->suspended_at) <span class="badge neutral">Suspended</span>@endif</summary>
                    <p>{{ $person->email }}</p>
                    @if($membership->accepted_at)
                    <form class="form-stack" method="post" action="{{ route('setup.pay-rate', $person) }}">
                        @csrf @method('PUT')
                        <label>Base pay rate (AUD/hr) <input name="base_pay_rate" type="number" min="0" max="99999999.99" step="0.01" value="{{ $membership->base_pay_rate }}" required></label>
                        <div><button class="button subdued">Save rate</button></div>
                    </form>
                    @endif
                    @if($membership->user_id !== auth()->id())
                        <form class="form-stack" method="post" action="{{ route('setup.member-role', $membership) }}">
                            @csrf @method('PUT')
                            <label>Role <select name="role">@foreach(\App\Models\OrganisationMembership::ROLES as $role)<option value="{{ $role }}" @selected($membership->role === $role)>{{ ucfirst($role) }}</option>@endforeach</select></label>
                            <div><button class="button subdued">Save role</button></div>
                        </form>
                        @if(! $membership->accepted_at)
                            <form method="post" action="{{ route('setup.member-cancel', $membership) }}">@csrf @method('DELETE')<button class="button subdued">Cancel invitation</button></form>
                        @elseif($membership->suspended_at)
                            <form method="post" action="{{ route('setup.member-reactivate', $membership) }}">@csrf<button class="button subdued">Restore access</button></form>
                        @else
                            <form method="post" action="{{ route('setup.member-suspend', $membership) }}">@csrf<button class="button subdued">Suspend access</button></form>
                        @endif
                    @endif
                </details>
            @endforeach
            {{ $memberships->links('pagination') }}
        </section>
        <section class="panel padded">
            <h2>Add a user</h2>
            <form class="form-stack" method="post" action="{{ route('setup.users') }}">
                @csrf
                @include('setup.account-fields')
                <label>Role <select name="role"><option value="staff">Staff</option><option value="manager" @selected(old('role') === 'manager')>Manager</option></select></label>
                <div><button class="button primary">Create user</button></div>
            </form>
            <h2 class="task-entry">Invite an existing account</h2>
            <form class="form-stack" method="post" action="{{ route('setup.invite-existing') }}">
                @csrf
                <label>Account email <input name="email" type="email" maxlength="255" required></label>
                <label>Role <select name="role"><option value="staff">Staff</option><option value="manager">Manager</option></select></label>
                <div><button class="button subdued">Invite account</button></div>
            </form>
        </section>
    </div>
@endif
@endsection
