@extends('layout')
@section('title', 'Timesheet review')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>Timesheet review</h1><p>Submitted weeks awaiting a decision.</p></div>
    <a class="button subdued" href="{{ route('timesheets.index') }}">← My timesheet</a>
</div>
<section class="panel" aria-label="Submitted weeks">
    <div class="table-wrap">
        <table><thead><tr><th scope="col">Staff member</th><th scope="col">Week starting</th><th scope="col">Hours</th><th scope="col">Review</th></tr></thead><tbody>
        @forelse($sheets as $sheet)
            <tr><td>{{ $sheet->user->name }}</td><td>{{ $sheet->week_start->format('j M Y') }}</td><td>{{ number_format($sheet->entries_sum_hours, 2) }}</td><td><a class="text-link" href="{{ route('timesheets.review', $sheet) }}">Open week →</a></td></tr>
        @empty
            <tr><td colspan="4"><div class="empty">No submitted weeks to review.</div></td></tr>
        @endforelse
        </tbody></table>
    </div>
    {{ $sheets->links('pagination') }}
</section>
@endsection
