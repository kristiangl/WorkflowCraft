@extends('layout')
@section('title', 'Document templates')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Document templates</h1><p>Brand the Word and PDF exports for this organisation.</p></div></div>
<section class="panel padded form-panel payroll-entitlements">
    <h2>Organisation details</h2>
    <form class="form-stack" method="post" action="{{ route('organisations.details') }}">
        @csrf
        @method('put')
        <div class="form-grid">
            <label>ABN <input name="abn" value="{{ old('abn', $organisation->abn) }}" inputmode="numeric" maxlength="20" placeholder="11 digits"></label>
            <label>Timezone <select name="timezone">@foreach(timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone', $organisation->timezone) === $zone)>{{ $zone }}</option>@endforeach</select></label>
        </div>
        <label>Business address <textarea name="address" rows="3" maxlength="500">{{ old('address', $organisation->address) }}</textarea></label>
        <label>How to pay <textarea name="payment_instructions" rows="4" maxlength="1000" placeholder="e.g. Bank: Example Bank&#10;BSB: 000-000  Account: 12345678&#10;Account name: Your Business Pty Ltd">{{ old('payment_instructions', $organisation->payment_instructions) }}</textarea></label>
        <p class="muted">Invoices show the ABN, address and payment details, and are titled “Tax invoice” when they include GST. The timezone sets “today” for timesheets, expenses, invoices and payroll.</p>
        <div><button class="button primary">Save organisation details</button></div>
    </form>
</section>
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
