@extends('layout')
@section('title', 'Leave')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Leave</h1><p>Request time off and view your posted balances.</p></div></div>
@include('partials.timesheet-tabs')
<section class="panel details"><dl>
    <div><dt>Annual leave balance</dt><dd>{{ number_format($balances['annual'] ?? 0, 2) }} h</dd></div>
    <div><dt>Personal leave balance</dt><dd>{{ number_format($balances['personal'] ?? 0, 2) }} h</dd></div>
</dl></section>
<div class="detail-grid">
    <section class="panel padded">
        <h2>{{ $admin ? 'Leave requests' : 'Your leave requests' }}</h2>
        @forelse($entries as $entry)
            <div class="task-entry">
                <div class="task-heading"><strong>{{ \App\Models\LeaveRequest::TYPES[$entry->leave_type] }} · {{ $entry->leave_date }}</strong><span class="badge {{ $entry->status === 'approved' ? 'green' : 'neutral' }}">{{ ucfirst($entry->status) }}</span></div>
                <p>{{ $entry->user->name }} · {{ number_format($entry->hours, 2) }} h</p>
                @if($admin && $entry->status === 'submitted' && $entry->user_id === auth()->id() && ! auth()->user()->maySelfReview(['admin']))
                    <p class="muted">Another administrator needs to review your own leave.</p>
                @elseif($entry->status === 'submitted' && $entry->user_id === auth()->id() && ! $admin)
                    <form method="post" action="{{ route('leave.cancel', $entry) }}">@csrf @method('DELETE')<button class="button subdued">Cancel request</button></form>
                @elseif($admin && $entry->status === 'submitted')
                    <form class="actions" method="post" action="{{ route('leave.review', $entry) }}">
                        @csrf<button class="button primary" name="decision" value="approved">Approve</button><button class="button subdued" name="decision" value="declined">Decline</button>
                    </form>
                @endif
            </div>
        @empty <p>No leave requests yet.</p> @endforelse
        {{ $entries->links('pagination') }}
    </section>
    <section class="panel padded">
        <h2>Request leave</h2>
        <form class="form-stack" method="post" action="{{ route('leave.request') }}">
            @csrf
            <label>Leave type <select name="leave_type">@foreach(\App\Models\LeaveRequest::TYPES as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></label>
            <div class="form-grid"><label>Date <input name="leave_date" type="date" required></label><label>Hours <input name="hours" type="number" min="0.01" max="24" step="0.01" required></label></div>
            <div><button class="button primary">Submit request</button></div>
        </form>
    </section>
</div>
<section class="panel padded payroll-entitlements">
    <h2>Recent changes to your leave balance</h2>
    @forelse($ledger as $record)
        <div class="task-entry task-heading"><span>{{ \App\Models\LeaveRequest::TYPES[$record->leave_type] }} · {{ $record->reason }}</span><strong>{{ $record->hours > 0 ? '+' : '' }}{{ number_format($record->hours, 2) }} h</strong></div>
    @empty <p>No leave has been posted.</p> @endforelse
</section>
@endsection
