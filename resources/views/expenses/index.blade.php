@extends('layout')
@section('title', 'Job expenses')
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('jobs.show', $job) }}">← {{ $job->name }}</a>
<div class="page-heading"><div><h1>Job expenses</h1><p>{{ $job->job_number }} · {{ $job->name }}</p></div></div>
<div class="detail-grid">
    <section class="panel padded">
        <h2>{{ $manager ? 'Submitted expenses' : 'Your expenses' }}</h2>
        @forelse($expenses as $expense)
            <details class="task-entry">
                <summary><strong>{{ $expense->description }}</strong><span class="badge {{ $expense->status === 'approved' ? 'green' : 'neutral' }}">{{ ucfirst($expense->status) }}</span></summary>
                <dl class="task-facts">
                    <div><dt>Date</dt><dd>{{ $expense->expense_date->format('j M Y') }}</dd></div>
                    <div><dt>Submitted by</dt><dd>{{ $expense->author->name }}</dd></div>
                    <div><dt>Cost</dt><dd>${{ number_format($expense->cost_amount, 2) }}</dd></div>
                    <div><dt>Charge-out</dt><dd>{{ $expense->is_billable ? '$'.number_format($expense->billable_amount, 2) : 'Non-billable' }}</dd></div>
                </dl>
                @if($expense->supplier)<p>{{ $expense->supplier }}</p>@endif
                @if($expense->review_note)<p class="latest-note">{{ $expense->review_note }}</p>@endif
                @if($expense->receipt_path)<a class="text-link" href="{{ route('jobs.expenses.receipt', [$job, $expense]) }}">Download receipt</a>@endif
                @if($manager && $expense->status === 'submitted' && $expense->user_id === auth()->id() && ! auth()->user()->maySelfReview())
                    <p class="muted">Another manager or administrator needs to review your own expense.</p>
                @elseif($manager && $expense->status === 'submitted')
                    <form class="form-stack" method="post" action="{{ route('jobs.expenses.review', [$job, $expense]) }}">
                        @csrf
                        <label>Review note <textarea name="review_note" rows="2" maxlength="2000" placeholder="Required when returning an expense"></textarea></label>
                        <div class="actions">
                            <button class="button primary" name="decision" value="approved">Approve</button>
                            <button class="button subdued" name="decision" value="returned">Return for changes</button>
                        </div>
                    </form>
                @elseif($expense->status === 'returned' && $expense->user_id === auth()->id())
                    <form class="form-stack" method="post" action="{{ route('jobs.expenses.resubmit', [$job, $expense]) }}">
                        @csrf @method('PUT')
                        @include('expenses.fields')
                        <div><button class="button primary">Resubmit expense</button></div>
                    </form>
                @endif
            </details>
        @empty
            <p>No expenses to display for this job.</p>
        @endforelse
        {{ $expenses->links('pagination') }}
    </section>
    <section class="panel padded">
        <h2>Log an expense</h2>
        <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('jobs.expenses.store', $job) }}">
            @csrf
            @include('expenses.fields', ['expense' => null])
            <label>Receipt <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png"><small>PDF, JPEG or PNG, up to 10 MB.</small></label>
            <div><button class="button primary">Submit expense</button></div>
        </form>
    </section>
</div>
@endsection
