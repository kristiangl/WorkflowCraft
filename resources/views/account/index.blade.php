@extends('layout')
@section('title', 'My account')
@section('mode', 'app-shell')
@section('content')
@php($user = auth()->user())
<div class="page-heading">
    <div><h1>My account</h1><p>{{ $user->name }} · {{ ucfirst($user->organisationRole()) }} in {{ request()->attributes->get('organisation_membership')?->organisation->name ?? 'this organisation' }}</p></div>
    <div class="actions">
        <a class="button subdued" href="{{ route('organisations.index') }}">⇄ Switch organisation</a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="button subdued">Sign out</button></form>
    </div>
</div>
@include('partials.account-tabs')
<div class="detail-grid">
    <section class="panel padded">
        <h2>Profile</h2>
        @if(session('status') === 'profile-information-updated')<p class="notice" role="status">Profile saved.</p>@endif
        @if($errors->updateProfileInformation->any())<div class="errors" role="alert"><ul>@foreach($errors->updateProfileInformation->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('user-profile-information.update') }}" class="form-stack">
            @csrf @method('PUT')
            <label>Name <input name="name" value="{{ old('name', $user->name) }}" maxlength="255" autocomplete="name" required></label>
            <label>Work email <input name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="username" required></label>
            <label>Current password <input name="current_password" type="password" autocomplete="current-password" placeholder="Required to change your email"></label>
            <div><button class="button primary">Save profile</button></div>
        </form>
    </section>
    <section class="panel padded">
        <h2>My work</h2>
        <div class="link-list">
            <a href="{{ route('timesheets.index') }}"><strong>My timesheet</strong><small>Enter and submit this week’s time</small></a>
            <a href="{{ route('leave.index') }}"><strong>Leave</strong><small>Request time off and see your balances</small></a>
            <a href="{{ route('timesheets.history') }}"><strong>Imported time</strong><small>Your historical WorkflowMax entries</small></a>
            <a href="{{ route('account.security') }}"><strong>Sign-in security</strong><small>Password, authenticator app and passkeys</small></a>
            <a href="{{ route('organisations.index') }}"><strong>Switch organisation</strong><small>Open another workspace you belong to</small></a>
        </div>
    </section>
</div>
@endsection
