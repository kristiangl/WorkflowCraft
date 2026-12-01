@extends('layout')
@section('title', 'Reports')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Reports</h1><p>Saved reports for {{ \App\Models\Organisation::current()->name }}.</p></div>
    @if($admin)
        <div class="actions">
            <form method="post" action="{{ route('reports.starters') }}">@csrf<button class="button subdued">Add starter reports</button></form>
            <details class="column-picker"><summary class="button primary">New report</summary>
                <div>@foreach($types as $type => $label)<a class="text-link" href="{{ route('reports.create', ['type' => $type]) }}">{{ $label }} report</a>@endforeach</div>
            </details>
        </div>
    @endif
</div>
<section class="panel">
    <div class="table-wrap"><table>
        <thead><tr><th scope="col">Report</th><th scope="col">Type</th><th scope="col">Description</th>@if($admin)<th scope="col">Shared with</th>@endif</tr></thead>
        <tbody>
        @forelse($reports as $report)
            <tr>
                <td><a class="text-link" href="{{ route('reports.show', $report) }}">{{ $report->name }}</a></td>
                <td>{{ $types[$report->type] ?? $report->type }}</td>
                <td>{{ $report->description }}</td>
                @if($admin)<td>{{ count($report->viewer_ids ?? []) ? count($report->viewer_ids).' '.Str::plural('member', count($report->viewer_ids)) : 'Admins only' }}</td>@endif
            </tr>
        @empty
            <tr><td colspan="4">{{ $admin ? 'No saved reports yet. Start with the starter reports or build your own.' : 'No reports have been shared with you.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
