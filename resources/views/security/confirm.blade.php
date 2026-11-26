@extends('layout')
@section('title', 'Confirm password')
@section('mode', 'setup-screen')
@section('content')
<section class="panel setup-panel">
    <div class="setup-banner">@include('partials.wordmark')</div>
    <div class="padded">
        <h1>Confirm your password</h1>
        <p>Confirm your password to manage your security settings.</p>
        <form method="post" action="{{ route('password.confirm.store') }}" class="form-stack">
            @csrf
            <label>Password <input name="password" type="password" autocomplete="current-password" required autofocus></label>
            <div><button class="button primary">Continue →</button></div>
        </form>
    </div>
</section>
@endsection
