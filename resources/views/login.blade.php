@extends('layout')
@section('title', 'Sign in')
@section('mode', 'login-screen')
@section('content')
<section class="login-card">
    <div class="brand"><span class="brand-mark" aria-hidden="true">W</span><span>WorkflowCraft</span></div>
    <h1>Sign in</h1>
    <p>Access your operations workspace.</p>
    <form action="{{ route('login') }}" method="post" class="form-stack">
        @csrf
        <label>Email <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
        <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
        <button type="submit" class="button primary">Sign in →</button>
    </form>
</section>
@endsection
