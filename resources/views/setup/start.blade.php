@extends('layout')
@section('title', 'Set up WorkflowCraft')
@section('mode', 'setup-screen')
@section('content')
<section class="panel setup-panel">
    <div class="setup-banner">@include('partials.wordmark')</div>
    <div class="padded">
        <p class="setup-step">Step 1 of 3</p>
        <h1>Create your organisation</h1>
        <p>Set the organisation name and create the first administrator account.</p>
        <form class="form-stack" method="post" action="{{ route('setup.create') }}">
            @csrf
            @if($codeRequired)
                <label>Setup code <input name="setup_code" value="{{ old('setup_code') }}" autocomplete="off" spellcheck="false" required></label>
                <p class="muted">Open <code>{{ $codePath }}</code> in the application directory on your host to find the code. For a ZIP installation the application directory is the hidden <code>.workflowcraft-…</code> folder in your hosting account’s home directory.</p>
            @endif
            <label>Organisation name <input name="organisation" value="{{ old('organisation') }}" maxlength="255" required autofocus></label>
            @include('setup.account-fields')
            <div><button class="button primary">Create organisation →</button></div>
        </form>
    </div>
</section>
@endsection
