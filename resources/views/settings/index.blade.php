@extends('layout')
@section('title', 'Settings')
@section('mode', 'app-shell')
@section('content')
@php($v = fn (string $key) => old($key, $settings[$key]))
<div class="page-heading"><div><h1>Settings</h1><p>Organisation details, numbering, invoicing, time and security for {{ $organisation->name }}.</p></div></div>
@include('partials.settings-tabs')
<form method="post" action="{{ route('settings.update') }}" class="settings-form">
    @csrf @method('PUT')
    <section class="panel padded form-panel">
        <h2>Organisation</h2>
        <div class="form-grid">
            <label>ABN <input name="abn" value="{{ old('abn', $organisation->abn) }}" inputmode="numeric" maxlength="20" placeholder="11 digits"></label>
            <label>Timezone <select name="timezone">@foreach(timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone', $organisation->timezone) === $zone)>{{ $zone }}</option>@endforeach</select></label>
        </div>
        <label>Business address <textarea name="address" rows="3" maxlength="500">{{ old('address', $organisation->address) }}</textarea></label>
    </section>

    <section class="panel padded form-panel">
        <h2>Numbering</h2>
        <h3>Invoices</h3>
        <div class="form-grid">
            <label>Prefix <input name="invoice_prefix" value="{{ $v('invoice_prefix') }}" maxlength="20" data-number="invoice"></label>
            <label>Pad to digits <input name="invoice_pad" type="number" min="0" max="10" value="{{ $v('invoice_pad') }}" required data-number="invoice"></label>
            <label>Next number <input name="invoice_next" type="number" min="1" value="{{ $v('invoice_next') }}" required data-number="invoice"></label>
            <p class="muted">The next invoice will be <strong data-preview="invoice"></strong>. Numbers already used are skipped. The prefix can include {FY} for the financial year (2627 for July 2026 to June 2027), {YYYY} or {YY}, taken from the invoice date.</p>
        </div>
        <h3>Jobs</h3>
        <input type="hidden" name="job_auto" value="0">
        <label class="check"><input type="checkbox" name="job_auto" value="1" @checked($v('job_auto'))> Number new jobs automatically (a number typed on the job form still wins)</label>
        <div class="form-grid">
            <label>Prefix <input name="job_prefix" value="{{ $v('job_prefix') }}" maxlength="20" data-number="job"></label>
            <label>Pad to digits <input name="job_pad" type="number" min="0" max="10" value="{{ $v('job_pad') }}" required data-number="job"></label>
            <label>Next number <input name="job_next" type="number" min="1" value="{{ $v('job_next') }}" required data-number="job"></label>
            <p class="muted">The next job will be <strong data-preview="job"></strong>.</p>
        </div>
    </section>

    <section class="panel padded form-panel">
        <h2>Invoicing</h2>
        <div class="form-grid">
            <label>Payment terms <input name="payment_term_days" type="number" min="0" max="365" value="{{ $v('payment_term_days') }}" required></label>
            <label>&nbsp;<select name="payment_term_rule">
                @foreach(['after_invoice' => 'day(s) after the invoice date', 'following_month' => 'day of the following month', 'current_month' => 'day of the current month', 'after_month_end' => 'day(s) after the end of the month'] as $rule => $label)
                    <option value="{{ $rule }}" @selected($v('payment_term_rule') === $rule)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Timesheet notes on invoices <select name="timesheet_notes">
                <option value="none" @selected($v('timesheet_notes') === 'none')>Leave out notes</option>
                <option value="task" @selected($v('timesheet_notes') === 'task')>Add notes to the task line</option>
                <option value="detail" @selected($v('timesheet_notes') === 'detail')>Show date, staff and notes for each entry</option>
            </select></label>
            <label>When an invoice is approved, move its job to <select name="invoiced_job_state">
                <option value="">Leave the job as it is</option>
                @foreach(['active' => 'Active', 'on_hold' => 'On hold', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $state => $label)
                    <option value="{{ $state }}" @selected($v('invoiced_job_state') === $state)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Cost markup % <input name="cost_markup" type="number" min="0" max="1000" step="0.01" value="{{ $v('cost_markup') }}" required><small>Sets a cost’s charge-out amount when none is entered.</small></label>
        </div>
        <label>Payment advice heading <input name="payment_advice_heading" value="{{ $v('payment_advice_heading') }}" maxlength="120"></label>
        <label>Payment advice <textarea name="payment_instructions" rows="5" maxlength="1000" placeholder="Bank, BSB, account number and account name">{{ old('payment_instructions', $organisation->payment_instructions) }}</textarea><small>Printed on invoices, and available to Word templates as «PaymentAdviceHeading» and «PaymentAdviceText».</small></label>
    </section>

    <section class="panel padded form-panel">
        <h2>Invoice PDFs</h2>
        <p class="muted">Word downloads always use your uploaded Word template when there is one.</p>
        <div class="choice-list">
            <label class="check"><input type="radio" name="invoice_pdf_layout" value="built_in" @checked($v('invoice_pdf_layout') === 'built_in')> Standard layout</label>
            <label class="check"><input type="radio" name="invoice_pdf_layout" value="designed" @checked($v('invoice_pdf_layout') === 'designed')> Layout designed in WorkflowCraft
                — <a class="text-link" href="{{ route('templates.layout.edit') }}">{{ $hasDesign ? 'edit the layout' : 'design it' }}</a></label>
            <label class="check"><input type="radio" name="invoice_pdf_layout" value="word" @checked($v('invoice_pdf_layout') === 'word') @disabled(! $hasWord)> Uploaded Word template, converted with LibreOffice
                @unless($hasWord)— <a class="text-link" href="{{ route('templates.index') }}">upload one first</a>@endunless</label>
        </div>
        @if($v('invoice_pdf_layout') === 'word' && ! $converter)<p class="errors">LibreOffice is not set up, so invoice PDFs use the standard layout until it is.</p>@endif
        @if($installationAdmin)
            <label>LibreOffice program <input name="soffice_path" value="{{ old('soffice_path', \App\Models\Organisation::installation()->setting('soffice_path')) }}" maxlength="500" placeholder="/home/you/libreoffice/squashfs-root/opt/libreoffice25.2/program/soffice">
                <small>{{ $converter ? 'In use: '.$converter : 'Not found.' }} The full path to soffice, checked when you save. WORKFLOWCRAFT_SOFFICE_BIN in .env takes priority. This applies to every organisation on this installation.</small></label>
        @endif
    </section>

    <section class="panel padded form-panel">
        <h2>Time</h2>
        <div class="form-grid">
            <label>Round time entries up to <select name="time_rounding">
                @foreach([0 => 'No rounding', 5 => 'Nearest 5 minutes', 6 => 'Nearest 6 minutes', 10 => 'Nearest 10 minutes', 15 => 'Nearest 15 minutes', 20 => 'Nearest 20 minutes', 30 => 'Nearest 30 minutes'] as $minutes => $label)
                    <option value="{{ $minutes }}" @selected((int) $v('time_rounding') === $minutes)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Show time as <select name="time_format">
                <option value="decimal" @selected($v('time_format') === 'decimal')>Decimal, e.g. 1.50</option>
                <option value="clock" @selected($v('time_format') === 'clock')>Hours and minutes, e.g. 1:30</option>
            </select></label>
        </div>
        <div class="form-grid">
            <label>Timesheet period <select name="timesheet_period">
                <option value="weekly" @selected($v('timesheet_period') === 'weekly')>Weekly, Monday to Sunday</option>
                <option value="fortnightly" @selected($v('timesheet_period') === 'fortnightly')>Fortnightly</option>
            </select></label>
            <label>Fortnights start on <input type="date" name="timesheet_anchor" value="{{ $v('timesheet_anchor') ?: now(\App\Models\Organisation::timezone())->startOfWeek(\Carbon\CarbonImmutable::MONDAY)->toDateString() }}">
                <small>Any Monday that begins a fortnight, such as the start of a pay period. Used when timesheets are fortnightly.</small></label>
        </div>
        <p class="muted">Changing the period applies to timesheets started from now on. Existing timesheets keep their dates.</p>
        <input type="hidden" name="future_time" value="0">
        <label class="check"><input type="checkbox" name="future_time" value="1" @checked($v('future_time'))> Allow time entries on future dates, for example to plan the rest of the week or add calendar events ahead of time</label>
    </section>

    <section class="panel padded form-panel">
        <h2>Reviews</h2>
        <input type="hidden" name="self_review" value="0">
        <label class="check"><input type="checkbox" name="self_review" value="1" @checked($v('self_review'))> Let managers and administrators approve their own timesheets and expenses, and administrators their own leave</label>
        <p class="muted">Leave this off to require a second person to review. Turn it on for a small team where everyone reviews their own work.</p>
    </section>

    <section class="panel padded form-panel" id="leave">
        <h2>Payroll and leave</h2>
        <div class="form-grid">
            <label>Full-time hours per day <input name="full_time_hours_per_day" type="number" min="1" max="24" step="0.01" value="{{ $v('full_time_hours_per_day') }}" required>
                <small>A full-time day, Monday to Friday. Leave entitlements are set as full-time days, and everyone accrues pro rata to the ordinary hours they work.</small></label>
            <label>Super guarantee rate (%) <input name="super_rate" type="number" min="0" max="100" step="0.01" value="{{ $v('super_rate') }}" required>
                <small>Paid on ordinary time earnings: ordinary hours and paid leave, not overtime. A person’s own rate in Finance → Payroll overrides it.</small></label>
        </div>
    </section>

    <section class="panel padded form-panel">
        <h2>Lock dates</h2>
        <div class="form-grid">
            <label>WIP lock date <input name="wip_lock_date" type="date" value="{{ $v('wip_lock_date') }}"><small>Nobody can add, change or remove time entries or costs dated on or before this date.</small></label>
            <label>Period lock date <input name="period_lock_date" type="date" value="{{ $v('period_lock_date') }}"><small>Nobody can create, change, approve or void invoices dated on or before this date. Payments can still be recorded.</small></label>
        </div>
    </section>

    <section class="panel padded form-panel">
        <h2>Security</h2>
        <input type="hidden" name="require_two_factor" value="0">
        <label class="check"><input type="checkbox" name="require_two_factor" value="1" @checked($v('require_two_factor'))> Require every member to set up an authenticator app or a passkey before using this organisation</label>
        @if($installationAdmin)
            <label>Keep people signed in for <select name="remember_days">
                @foreach([0 => 'Don’t offer (sign in each browser session)', 1 => '1 day', 7 => '7 days', 14 => '14 days', 30 => '30 days', 60 => '60 days', 90 => '90 days', 180 => '180 days', 365 => '1 year'] as $days => $label)
                    <option value="{{ $days }}" @selected((int) \App\Models\Organisation::installation()->setting('remember_days') === $days)>{{ $label }}</option>
                @endforeach
            </select><small>How long “Keep me signed in” on the sign-in page lasts on a device. Signing out ends it. This applies to every organisation on this installation.</small></label>
        @endif
    </section>

    <section class="panel padded form-panel" id="wallboard">
        <h2>Office wallboard</h2>
        <p>Show the job board on an office screen without signing in to anyone’s account. The screen asks for this password once and remembers it; changing the password locks every screen until it is entered again.</p>
        <input type="hidden" name="wallboard_enabled" value="0">
        <label class="check"><input type="checkbox" name="wallboard_enabled" value="1" @checked($v('wallboard_enabled'))> Allow the office wallboard to be opened with a password</label>
        <div class="form-grid">
            <label>{{ $organisation->setting('wallboard_password') ? 'New wallboard password' : 'Wallboard password' }} <input type="password" name="wallboard_password" minlength="8" maxlength="255" autocomplete="new-password" placeholder="{{ $organisation->setting('wallboard_password') ? 'Leave blank to keep the current one' : 'At least 8 characters' }}"></label>
            <label>Refresh the screen every <select name="wallboard_refresh">
                @foreach([1 => '1 minute', 2 => '2 minutes', 5 => '5 minutes', 10 => '10 minutes', 15 => '15 minutes', 30 => '30 minutes'] as $minutes => $label)
                    <option value="{{ $minutes }}" @selected((int) $v('wallboard_refresh') === $minutes)>{{ $label }}</option>
                @endforeach
            </select></label>
        </div>
        @if($organisation->setting('wallboard_enabled') && $organisation->setting('wallboard_password'))
            <label>Wallboard address <input readonly value="{{ route('wallboard.public', $organisation) }}" onclick="this.select()"><small>Open this on the office screen.</small></label>
        @endif
    </section>

    <div class="settings-save"><button class="button primary">Save settings</button></div>
</form>
<script>
document.querySelectorAll('[data-preview]').forEach(preview => {
    const kind = preview.dataset.preview;
    const field = name => document.querySelector(`[name="${kind}_${name}"]`);
    const render = () => {
        const pad = Math.max(0, Math.min(10, parseInt(field('pad').value || '0', 10)));
        const today = new Date();
        const start = today.getMonth() >= 6 ? today.getFullYear() : today.getFullYear() - 1;
        const prefix = field('prefix').value.replaceAll('{FY}', String(start).slice(-2) + String(start + 1).slice(-2))
            .replaceAll('{YYYY}', String(today.getFullYear())).replaceAll('{YY}', String(today.getFullYear()).slice(-2));
        preview.textContent = prefix + String(parseInt(field('next').value || '1', 10)).padStart(pad, '0');
    };
    document.querySelectorAll(`[data-number="${kind}"]`).forEach(input => input.addEventListener('input', render));
    render();
});
</script>
@endsection
