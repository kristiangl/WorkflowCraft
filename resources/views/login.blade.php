@extends('layout')
@section('title', 'Sign in')
@section('mode', 'login-screen')
@section('content')
<div class="login-layout">
    <div class="login-brand">
        @include('partials.wordmark')
        <div class="login-art" aria-hidden="true"><i></i><i></i><i></i></div>
    </div>
    <section class="login-card" aria-labelledby="login-heading">
        <h1 id="login-heading">Sign in</h1>
        <p>Enter your work email and password.</p>
        @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        <form action="{{ route('login') }}" method="post" class="form-stack">
            @csrf
            <label>Work email <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
            <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
            @if($rememberDays)
                <label class="check"><input type="checkbox" name="remember" value="1" checked> Keep me signed in on this device for {{ $rememberDays === 1 ? '1 day' : $rememberDays.' days' }}</label>
            @endif
            <button type="submit" class="button primary">Sign in <span aria-hidden="true">→</span></button>
            <a class="text-link" href="{{ route('password.request') }}">Forgot your password?</a>
        </form>
        <form class="form-stack" data-passkey="login" action="{{ route('passkey.login') }}" data-options="{{ route('passkey.login-options') }}">
            @csrf
            <button class="button subdued" disabled>Sign in with a passkey</button>
            <p data-passkey-status role="status"></p>
        </form>
        <script src="{{ \App\Support\Asset::url('passkeys.js') }}" defer></script>
    </section>
</div>
@endsection
