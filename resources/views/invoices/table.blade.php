<div class="table-wrap"><table><thead><tr>
    <th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Client · job</th><th scope="col">Total</th><th scope="col">Balance</th><th scope="col">Status</th>
</tr></thead><tbody>
@forelse($invoices as $invoice)
    @php($total = $invoice->totals()['total'])
    <tr>
        <td><a class="text-link" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number() }}</a></td>
        <td>{{ $invoice->invoice_date->format('j M Y') }}</td>
        <td>{{ $invoice->client_name }}{{ $invoice->job ? ' · '.$invoice->job->job_number : '' }}</td>
        <td>${{ number_format($total / 100, 2) }}</td>
        <td>{{ $invoice->status === 'void' ? '—' : '$'.number_format($invoice->balanceCents() / 100, 2) }}</td>
        <td><span class="badge {{ $invoice->status === 'paid' ? 'green' : ($invoice->status === 'approved' ? 'amber' : 'neutral') }}">{{ $invoice->status === 'approved' ? 'Unpaid' : ucfirst($invoice->status) }}</span></td>
    </tr>
@empty
    <tr><td colspan="6">No invoices to show.</td></tr>
@endforelse
</tbody></table></div>
{{ $invoices->links('pagination') }}
