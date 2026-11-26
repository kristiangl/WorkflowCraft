@extends('layout')
@section('title', 'Verify sign-in')
@section('mode', 'setup-screen')
@section('content')
<section class="panel setup-panel">
    <div class="setup-banner">@include('partials.wordmark')</div>
    <div class="padded">
        <h1>Verify sign-in</h1>
        <p>Enter the six-digit code from your authenticator app.</p>
        <form method="post" action="{{ route('two-factor.login.store') }}" class="form-stack">
            @csrf
            <label>Authenticator code <input name="code" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" required autofocus></label>
            <div><button class="button primary">Verify →</button></div>
        </form>
        <details class="task-entry">
            <summary>Use a recovery code</summary>
            <form method="post" action="{{ route('two-factor.login.store') }}" class="form-stack">
                @csrf
                <label>Recovery code <input name="recovery_code" autocomplete="off" required></label>
                <div><button class="button subdued">Verify with recovery code</button></div>
            </form>
        </details>
    </div>
</section>
@endsection
