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
            <label>Organisation name <input name="organisation" value="{{ old('organisation') }}" maxlength="255" required autofocus></label>
            @include('setup.account-fields')
            <div><button class="button primary">Create organisation →</button></div>
        </form>
    </div>
</section>
@endsection
