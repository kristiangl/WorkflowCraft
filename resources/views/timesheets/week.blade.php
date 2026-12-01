@extends('layout')
@section('title', $review ? 'Review timesheet' : 'Timesheets')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div>
        @if($review)<a class="text-link back" href="{{ route('timesheets.queue') }}">← Review queue</a>@endif
        <h1>{{ $review ? $sheet->user->name : 'Weekly timesheet' }}</h1>
        <p>{{ $start->format('j M') }} – {{ $start->addDays(6)->format('j M Y') }} <span class="badge {{ $sheet?->status === 'approved' ? 'green' : 'neutral' }}">{{ ucfirst($sheet?->status ?? 'draft') }}</span></p>
    </div>
    @unless($review)
        <div class="actions">
            <a class="button subdued" href="{{ route('timesheets.index', ['week' => $start->subWeek()->toDateString()]) }}">← Previous week</a>
            <a class="button subdued" href="{{ route('timesheets.index', ['week' => $start->addWeek()->toDateString()]) }}">Next week →</a>
        </div>
    @endunless
</div>
@unless($review)@include('partials.timesheet-tabs')@endunless
@if($sheet?->review_note)<p class="notice">{{ $sheet->review_note }}</p>@endif
<section class="panel padded timesheet-summary" aria-label="Hours by day">
    @foreach(range(0, 6) as $offset)
        @php($day = $start->addDays($offset))
        <div><time datetime="{{ $day->toDateString() }}">{{ $day->format('D j') }}</time><strong>{{ number_format($entries->filter(fn ($entry) => $entry->entry_date->toDateString() === $day->toDateString())->sum('hours'), 2) }}</strong>@php($dayLeave = $leave->where('status', '!=', 'declined')->filter(fn ($request) => substr((string) $request->leave_date, 0, 10) === $day->toDateString())->sum('hours'))@if($dayLeave)<small>+ {{ number_format($dayLeave, 2) }} h leave</small>@endif</div>
    @endforeach
    <div class="timesheet-total"><span>Total hours</span><strong>{{ number_format($entries->sum('hours'), 2) }}</strong>@if($leave->where('status', '!=', 'declined')->isNotEmpty())<small>+ {{ number_format($leave->where('status', '!=', 'declined')->sum('hours'), 2) }} h leave</small>@endif</div>
</section>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Time entries</h2>
        @forelse($entries as $entry)
            <details class="task-entry" @if((string) old('entry_form') === (string) $entry->id) open @endif>
                <summary><strong>{{ $entry->assignment->job->job_number }} · {{ $entry->assignment->task->name }}{{ $entry->assignment->label ? ' · '.$entry->assignment->label : '' }}</strong> <span class="badge neutral">{{ $entry->entry_date->format('D j M') }} · {{ $entry->hours }} h</span></summary>
                @if($entry->notes)<p class="latest-note">{{ $entry->notes }}</p>@endif
                <p>{{ $entry->is_billable ? 'Billable' : 'Non-billable' }} · {{ $entry->multiplier }}× pay{{ $entry->multiply_billable ? ' and charge-out' : '' }} · {{ $entry->is_ordinary ? 'Ordinary hours' : 'Not ordinary hours' }}</p>
                @if($review && auth()->user()->organisationRole() === 'admin')
                    <p>Labour cost ${{ $entry->labourCost() }} · Charge-out ${{ $entry->chargeOut() }}</p>
                @endif
                @if($review && ($canDecide ?? false) && $sheet->status === 'submitted')
                    <form class="form-stack" method="post" action="{{ route('timesheets.adjust', [$sheet, $entry]) }}">
                        @csrf @method('PUT')
                        <label>Pay multiplier <input type="number" name="multiplier" step="0.01" min="0.01" max="9.99" value="{{ $entry->multiplier }}" required></label>
                        <input type="hidden" name="multiply_billable" value="0">
                        <label class="check"><input type="checkbox" name="multiply_billable" value="1" @checked($entry->multiply_billable)> Apply multiplier to charge-out too</label>
                        <input type="hidden" name="is_ordinary" value="0">
                        <label class="check"><input type="checkbox" name="is_ordinary" value="1" @checked($entry->is_ordinary)> Ordinary hours for leave accrual</label>
                        <div><button class="button subdued">Save pay settings</button></div>
                    </form>
                @endif
                @if($editable)
                    @include('timesheets.entry-form', ['entry' => $entry])
                    <form class="form-stack" method="post" action="{{ route('timesheets.delete', $entry) }}">
                        @csrf @method('DELETE')
                        <div><button class="button subdued">Remove entry</button></div>
                    </form>
                @endif
            </details>
        @empty
            <p>No time recorded this week.</p>
        @endforelse
        @if($leave->isNotEmpty())
            <h3 class="subheading">Leave</h3>
            @foreach($leave as $request)
                <div class="task-entry task-heading">
                    <span><strong>{{ \App\Models\LeaveRequest::TYPES[$request->leave_type] }}</strong> <span class="badge neutral">{{ \Carbon\CarbonImmutable::parse($request->leave_date)->format('D j M') }} · {{ number_format($request->hours, 2) }} h</span>
                        <span class="badge {{ $request->status === 'approved' ? 'green' : 'neutral' }}">{{ ucfirst($request->status) }}</span></span>
                    @if(! $review && $request->status === 'submitted')
                        <form method="post" action="{{ route('leave.cancel', $request) }}">@csrf @method('DELETE')<button class="button subdued">Cancel</button></form>
                    @endif
                </div>
            @endforeach
        @endif
        @if($editable && $entries->isNotEmpty())
            <form class="form-stack" method="post" action="{{ route('timesheets.submit', $sheet) }}">
                @csrf
                <div><button class="button primary">Submit week for review</button></div>
            </form>
        @endif
    </section>
    @if($editable)
        <section class="panel padded">
            <h2>Add time or leave</h2>
            @include('timesheets.entry-form', ['entry' => null])
            @if($assignments->isEmpty())<p class="muted">An open job task is needed before you can add time. Leave can be requested now.</p>@endif
        </section>
    @elseif($review && ! ($canDecide ?? false))
        <section class="panel padded">
            <h2>Review decision</h2>
            <p>Another manager or administrator needs to review your own timesheet.</p>
        </section>
    @elseif($review && $sheet->status === 'approved')
        <section class="panel padded">
            <h2>Reopen week</h2>
            <p>Return an approved week for corrections. Weeks that are invoiced or in a locked payroll period stay closed.</p>
            <form class="form-stack" method="post" action="{{ route('timesheets.decide', $sheet) }}">
                @csrf
                <label>Reason <textarea name="review_note" maxlength="2000" rows="3" required>{{ old('review_note') }}</textarea></label>
                <div><button class="button subdued" name="decision" value="reopened">Reopen for changes</button></div>
            </form>
        </section>
    @elseif($review && $sheet->status === 'submitted')
        <section class="panel padded">
            <h2>Review decision</h2>
            <form class="form-stack" method="post" action="{{ route('timesheets.decide', $sheet) }}">
                @csrf
                <label>Review note <textarea name="review_note" maxlength="2000" rows="3" placeholder="Required when returning a week">{{ old('review_note') }}</textarea></label>
                <div class="actions">
                    <button class="button primary" name="decision" value="approved">Approve week</button>
                    <button class="button subdued" name="decision" value="returned">Return for changes</button>
                </div>
            </form>
        </section>
    @endif
</div>
<script src="{{ asset('timesheet-entry.js') }}" defer></script>
@endsection
