@extends('layout')
@section('title', 'Payroll')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>Payroll</h1><p>Lock approved hours and post leave accrual for a pay period.</p></div>
    <a class="button subdued" href="{{ route('leave.index') }}">Review leave</a>
</div>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Pay periods</h2>
        @forelse($periods as $period)
            <div class="task-entry task-heading"><a class="text-link" href="{{ route('payroll.show', $period) }}">{{ $period->start_date }} – {{ $period->end_date }}</a><span class="badge {{ $period->locked_at ? 'green' : 'neutral' }}">{{ $period->locked_at ? 'Locked' : 'Open' }}</span></div>
        @empty <p>No pay periods yet.</p> @endforelse
        {{ $periods->links('pagination') }}
    </section>
    <section class="panel padded">
        <h2>New pay period</h2>
        <form class="form-stack" method="post" action="{{ route('payroll.create') }}">
            @csrf
            <div class="form-grid"><label>Start date <input name="start_date" type="date" required></label><label>End date <input name="end_date" type="date" required></label></div>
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
