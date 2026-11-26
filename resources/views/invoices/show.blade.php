@extends('layout')
@section('title', $invoice->number())
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('invoices.index') }}">← Invoice register</a>
<div class="page-heading">
    <div><h1>{{ $invoice->number() }}</h1><p>{{ $invoice->client_name }} · {{ $invoice->job->job_number }} · <span class="badge neutral">{{ ucfirst($invoice->status) }}</span></p></div>
    <div class="actions">
        <a class="button subdued" href="{{ route('invoices.export', [$invoice, 'pdf']) }}">{{ $invoice->title() }} PDF</a>
        <a class="button subdued" href="{{ route('invoices.export', [$invoice, 'docx']) }}">{{ $invoice->title() }} Word</a>
        @if(in_array($invoice->status, ['draft', 'approved', 'paid']))
            <form method="post" action="{{ route('invoices.transition', $invoice) }}" class="actions">
                @csrf
                @if($invoice->status === 'draft')
                    <button class="button primary" name="decision" value="approved">Approve invoice</button>
                    <button class="button subdued" name="decision" value="void">Void draft</button>
                @elseif($invoice->status === 'approved')
                    <button class="button primary" name="decision" value="paid">Mark paid</button>
                    <button class="button subdued" name="decision" value="void" onclick="return confirm('Void this invoice? Its time and expenses return to unbilled and the number is not reused.')">Void invoice</button>
                @else
                    <button class="button subdued" name="decision" value="approved">Mark unpaid</button>
                @endif
            </form>
        @endif
    </div>
</div>
<section class="panel details">
    <dl>
        <div><dt>Invoice date</dt><dd>{{ $invoice->invoice_date->format('j M Y') }}</dd></div>
        <div><dt>Due date</dt><dd>{{ $invoice->due_date->format('j M Y') }}</dd></div>
        @if($invoice->cutoff_date)<div><dt>Billing cutoff</dt><dd>{{ $invoice->cutoff_date->format('j M Y') }}</dd></div>@endif
    </dl>
</section>
<section class="panel">
    <div class="panel-heading"><h2>Invoice items</h2></div>
    <div class="table-wrap">
        <table><thead><tr><th scope="col">Description</th><th scope="col">Amount before GST</th><th scope="col">GST</th></tr></thead><tbody>
        @foreach($invoice->items as $item)
            <tr><td>{{ $item->description }}</td><td>${{ number_format($item->amount_cents / 100, 2) }}</td><td>
                @if($invoice->status === 'draft')
                    <form method="post" action="{{ route('invoices.tax', $invoice) }}" class="actions">
                        @csrf @method('PATCH')
                        <input type="hidden" name="item_id" value="{{ $item->id }}">
                        <label><span class="sr-only">GST for {{ $item->description }}</span><select name="gst_rate">
                            <option value="0" @selected($item->gst_rate === 0)>No GST</option>
                            <option value="10" @selected($item->gst_rate === 10)>10%</option>
                        </select></label>
                        <button class="button subdued">Save</button>
                    </form>
                @else
                    {{ $item->gst_rate === 0 ? 'No GST' : '10%' }}
                @endif
            </td></tr>
        @endforeach
        </tbody></table>
    </div>
    @php($totals = $invoice->totals())
    <div class="details"><dl>
        @foreach(['subtotal' => 'Subtotal', 'gst' => 'GST', 'total' => 'Total (AUD)'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd>${{ number_format($totals[$key] / 100, 2) }}</dd></div>
        @endforeach
    </dl></div>
</section>
@endsection
