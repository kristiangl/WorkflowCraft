@extends('layout')
@section('title', 'Reset password')
@section('mode', 'setup-screen')
@section('content')
<section class="panel setup-panel">
    <div class="setup-banner">@include('partials.wordmark')</div>
    <div class="padded">
        <h1>Reset your password</h1>
        <p>Enter your work email. If it belongs to an active account, we’ll email a reset link.</p>
        @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        <form method="post" action="{{ route('password.email') }}" class="form-stack">
            @csrf
            <label>Work email <input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
            <div><button class="button primary">Email reset link →</button></div>
        </form>
        <p><a class="text-link" href="{{ route('login') }}">Back to sign in</a></p>
    </div>
</section>
@endsection
