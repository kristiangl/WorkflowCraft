@extends('layout')
@section('title', 'Office wallboard')
@section('mode', 'login-screen')
@section('content')
<div class="login-layout">
    <div class="login-brand">
        @include('partials.wordmark')
        <div class="login-art" aria-hidden="true"><i></i><i></i><i></i></div>
    </div>
    <section class="login-card" aria-labelledby="wallboard-heading">
        <h1 id="wallboard-heading">Office wallboard</h1>
        <p>Enter the wallboard password for {{ $organisation->name }}. This screen will remember it.</p>
        <form action="{{ route('wallboard.unlock', $organisation) }}" method="post" class="form-stack">
            @csrf
            <label>Wallboard password <input type="password" name="password" autocomplete="current-password" required autofocus></label>
            <button type="submit" class="button primary">Open wallboard <span aria-hidden="true">→</span></button>
        </form>
    </section>
</div>
@endsection
