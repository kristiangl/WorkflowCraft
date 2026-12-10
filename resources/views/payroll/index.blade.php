@extends('layout')
@section('title', 'Payroll')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>Payroll</h1><p>Run pay for approved time and leave, with tax, super, payslips and leave accrual.</p></div>
    <a class="button subdued" href="{{ route('leave.index') }}">Review leave</a>
</div>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Pay periods</h2>
        @forelse($periods as $period)
            <div class="task-entry task-heading"><a class="text-link" href="{{ route('payroll.show', $period) }}">{{ \Carbon\CarbonImmutable::parse(substr((string) $period->start_date, 0, 10))->format('j M') }} – {{ \Carbon\CarbonImmutable::parse(substr((string) $period->end_date, 0, 10))->format('j M Y') }}</a><span class="badge {{ $period->locked_at ? 'green' : 'neutral' }}">{{ $period->locked_at ? 'Paid '.$period->paidOn()->format('j M') : 'Open' }}</span></div>
        @empty <p>No pay periods yet.</p> @endforelse
        {{ $periods->links('pagination') }}
    </section>
    <section class="panel padded">
        <h2>New pay period</h2>
        <form class="form-stack" method="post" action="{{ route('payroll.create') }}">
            @csrf
            <div class="form-grid">
                <label>Start date <input name="start_date" type="date" value="{{ $next['start'] ?? '' }}" required></label>
                <label>End date <input name="end_date" type="date" value="{{ $next['end'] ?? '' }}" required></label>
                <label>Payment date <input name="payment_date" type="date" value="{{ $next['end'] ?? '' }}"><small>Can change before finalising.</small></label>
            </div>
            <p class="muted">Each run pays approved time not yet paid, up to its end date, so late time is paid next run. A period can end up to a month ahead to pay early.</p>
            <div><button class="button primary">Create period</button></div>
        </form>
    </section>
</div>
<section class="panel padded job-tasks payroll-entitlements">
    <h2>Staff leave entitlements</h2>
    <p>Enter full-time leave days per year. Everyone accrues pro rata to the ordinary hours they work, measured against a full-time day of {{ rtrim(rtrim(number_format((float) \App\Models\Organisation::option('full_time_hours_per_day'), 2), '0'), '.') }} hours, five days a week (<a class="text-link" href="{{ route('settings.edit') }}#leave">change</a>). Use zero days for any leave type the person doesn’t accrue.</p>
    @foreach($memberships as $membership)
        <details class="task-entry">
            <summary><strong>{{ $membership->user->name }}</strong></summary>
            @foreach($profiles->get($membership->user_id, collect()) as $profile)
                <p>From {{ $profile->effective_from }} · {{ $profile->annual_leave_days }} annual days · {{ $profile->personal_leave_days }} personal days (full-time)</p>
            @endforeach
            <form class="form-stack task-entry" method="post" action="{{ route('payroll.pay-details', $membership->user) }}">
                @csrf @method('PUT')
                <h3>Tax and super</h3>
                <div class="form-grid">
                    <label>Tax-free threshold <select name="tax_free_threshold"><option value="1" @selected($membership->tax_free_threshold)>Claimed</option><option value="0" @selected(! $membership->tax_free_threshold)>Not claimed</option></select></label>
                    <label>Residency for tax <select name="tax_resident"><option value="1" @selected($membership->tax_resident)>Australian resident</option><option value="0" @selected(! $membership->tax_resident)>Foreign resident (enter tax each run)</option></select></label>
                    <label>Extra tax per week <input name="extra_tax_per_week" type="number" min="0" step="0.01" value="{{ $membership->extra_tax_per_week }}" required><small>For a HELP or other study loan, or an upward variation. Not calculated automatically.</small></label>
                    <label>Super rate (%) <input name="super_rate" type="number" min="0" max="100" step="0.01" value="{{ $membership->super_rate }}" placeholder="{{ \App\Models\Organisation::option('super_rate') }}"><small>Blank uses the organisation’s rate.</small></label>
                    <label>Super fund <input name="super_fund_name" maxlength="255" value="{{ $membership->super_fund_name }}"></label>
                    <label>Fund USI <input name="super_fund_usi" maxlength="30" value="{{ $membership->super_fund_usi }}"></label>
                    <label>Member number <input name="super_member_number" maxlength="50" value="{{ $membership->super_member_number }}"></label>
                </div>
                <div><button class="button subdued">Save tax and super</button></div>
            </form>
            <form class="form-stack" method="post" action="{{ route('payroll.entitlement', $membership->user) }}">
                @csrf
                <div class="form-grid">
                    <label>Effective date <input name="effective_from" type="date" required></label>
                    <label>Annual leave days per year (full-time) <input name="annual_leave_days" type="number" min="0" max="366" step="0.01" value="20" required></label>
                    <label>Personal leave days per year (full-time) <input name="personal_leave_days" type="number" min="0" max="366" step="0.01" value="10" required></label>
                </div>
                <div><button class="button primary">Save entitlement</button></div>
            </form>
            <form class="form-stack task-entry" method="post" action="{{ route('payroll.adjust', $membership->user) }}">
                @csrf
                <h3>Leave balance adjustment</h3>
                <div class="form-grid">
                    <label>Leave type <select name="leave_type"><option value="annual">Annual leave</option><option value="personal">Personal leave</option></select></label>
                    <label>Hours to add or subtract <input name="hours" type="number" min="-10000" max="10000" step="0.01" required></label>
                </div>
                <label>Reason <input name="reason" maxlength="255" placeholder="e.g. Opening balance" required></label>
                <div><button class="button subdued">Post adjustment</button></div>
            </form>
        </details>
    @endforeach
</section>
@endsection
