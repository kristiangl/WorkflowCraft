@extends('layout')
@section('title', $invoice->number())
@section('mode', 'app-shell')
@section('content')
<a class="text-link back" href="{{ route('invoices.index') }}">← Invoice register</a>
<div class="page-heading">
    <div><h1>{{ $invoice->number() }}</h1><p>{{ $invoice->client_name }}@if($invoice->job) · <a class="text-link" href="{{ route('jobs.show', $invoice->job) }}">{{ $invoice->job->job_number }}</a>@endif · <span class="badge neutral">{{ ucfirst($invoice->status) }}</span></p></div>
    <div class="actions">
        <a class="button subdued" href="{{ route('invoices.export', [$invoice, 'pdf']) }}">{{ $invoice->title() }} PDF</a>
        <a class="button subdued" href="{{ route('invoices.export', [$invoice, 'docx']) }}">{{ $invoice->title() }} Word</a>
        @if(in_array($invoice->status, ['draft', 'approved']))
            <form method="post" action="{{ route('invoices.transition', $invoice) }}" class="actions">
                @csrf
                @if($invoice->status === 'draft')
                    <button class="button primary" name="decision" value="approved">Approve invoice</button>
                    <button class="button subdued" name="decision" value="void">Void draft</button>
                @elseif($invoice->status === 'approved')
                    <button class="button primary" name="decision" value="paid">Mark paid in full</button>
                    @if($invoice->payments->isEmpty())
                        <button class="button subdued" name="decision" value="void" onclick="return confirm('Void this invoice? Its time and expenses return to unbilled and the number is not reused.')">Void invoice</button>
                    @endif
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
        @if($invoice->status !== 'void')<div><dt>Balance due</dt><dd>${{ number_format($invoice->balanceCents() / 100, 2) }}</dd></div>@endif
    </dl>
    @if($invoice->description)<p class="padded" style="white-space:pre-wrap">{{ $invoice->description }}</p>@endif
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
<details class="panel invoice-preview" @if($invoice->status === 'draft') open @endif>
    <summary class="panel-heading"><h2>Preview</h2><span class="text-link">Show or hide the preview</span></summary>
    <iframe src="{{ route('invoices.preview', $invoice) }}" title="Preview of {{ $invoice->number() }}" loading="lazy"></iframe>
    <p class="padded muted">The PDF lays out the same way; long tables continue onto extra pages. <a class="text-link" href="{{ route('invoices.export', [$invoice, 'pdf']) }}">Download the PDF</a></p>
</details>
@if($invoice->payments->isNotEmpty() || $invoice->status === 'approved')
    <div class="detail-grid">
        <section class="panel">
            <div class="panel-heading"><h2>Payments</h2></div>
            <div class="table-wrap"><table><thead><tr><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Reference</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead><tbody>
            @forelse($invoice->payments as $payment)
                <tr><td>{{ $payment->paid_on->format('j M Y') }}</td><td>${{ number_format($payment->amount_cents / 100, 2) }}</td><td>{{ $payment->reference }}</td>
                    <td>@if(in_array($invoice->status, ['approved', 'paid']))<form method="post" action="{{ route('invoices.payments.delete', [$invoice, $payment]) }}" onsubmit="return confirm('Remove this payment?')">@csrf @method('DELETE')<button class="button subdued">Remove</button></form>@endif</td></tr>
            @empty
                <tr><td colspan="4">No payments yet.</td></tr>
            @endforelse
            </tbody></table></div>
        </section>
        @if($invoice->status === 'approved')
            <section class="panel padded">
                <h2>Record a payment</h2>
                <form class="form-stack" method="post" action="{{ route('invoices.payments.store', $invoice) }}">
                    @csrf
                    <div class="form-grid">
                        <label>Date received <input type="date" name="paid_on" value="{{ old('paid_on', \App\Models\Organisation::today()) }}" max="{{ \App\Models\Organisation::today() }}" required></label>
                        <label>Amount (AUD) <input type="number" name="amount" step="0.01" min="0.01" value="{{ old('amount', number_format($invoice->balanceCents() / 100, 2, '.', '')) }}" required></label>
                    </div>
                    <label>Reference <input name="reference" value="{{ old('reference') }}" maxlength="255" placeholder="e.g. bank transfer reference"></label>
                    <div><button class="button primary">Record payment</button></div>
                </form>
            </section>
        @endif
    </div>
@endif
@endsection
