@extends('layout')
@section('title', 'Document templates')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Document templates</h1><p>Brand the Word and PDF exports for this organisation.</p></div></div>
@foreach($kinds as $kind => $label)
    @php($template = $templates->get($kind))
    <section class="panel padded form-panel payroll-entitlements">
        <h2>{{ $label }}</h2>
        <form class="form-stack" method="post" action="{{ route('templates.update', $kind) }}">
            @csrf
            @method('put')
            <div class="form-grid">
                <label>Title <input name="title" value="{{ $template?->title }}" placeholder="Use the export's standard title" maxlength="160"></label>
                <label>Accent colour <input type="color" name="colour" value="#{{ $template?->colour ?? '101C2D' }}" required></label>
            </div>
            <label>Footer <textarea name="footer" rows="3" maxlength="2000">{{ $template?->footer }}</textarea></label>
            <p class="muted">Use {title} to include the standard export title, {organisation} for the organisation name, or {reference} for the export reference.</p>
            <div><button class="button primary">Save {{ strtolower($label) }} template</button></div>
        </form>
    </section>
@endforeach
@endsection
