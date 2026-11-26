@extends('layout')
@section('title', 'Choose a new password')
@section('mode', 'setup-screen')
@section('content')
<section class="panel setup-panel">
    <div class="setup-banner">@include('partials.wordmark')</div>
    <div class="padded">
        <h1>Choose a new password</h1>
        <form method="post" action="{{ route('password.update') }}" class="form-stack">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <label>Work email <input name="email" type="email" value="{{ old('email', $request->email) }}" autocomplete="username" required></label>
            <label>New password <input name="password" type="password" minlength="12" autocomplete="new-password" required autofocus></label>
            <label>Confirm new password <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
            <div><button class="button primary">Save password →</button></div>
        </form>
    </div>
</section>
@endsection
