<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Organisation;
use App\Models\JobExpense;
use App\Models\TimesheetEntry;
use App\Models\WorkJob;
use App\Services\InvoiceBilling;
use App\Services\InvoiceDocument;
use App\Services\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeBilling($request);
        $status = $request->validate(['status' => 'nullable|in:draft,approved,paid,void'])['status'] ?? '';
        $invoices = Invoice::with('job', 'items', 'payments')->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $outstanding = $status === 'approved'
            ? Invoice::where('status', 'approved')->with('items', 'payments')->get()->sum(fn (Invoice $invoice) => $invoice->balanceCents())
            : 0;
        $jobs = WorkJob::where('billing_type', 'time_and_materials')->whereIn('state', ['active', 'on_hold'])->orderBy('job_number')->get();

        return view('invoices.index', compact('invoices', 'jobs', 'status', 'outstanding'));
    }

    public function create(Request $request, WorkJob $job, InvoiceBilling $billing)
    {
        $this->authorizeBilling($request);
        $data = $request->validate(['cutoff' => 'nullable|date_format:Y-m-d']);
        $cutoff = $data['cutoff'] ?? now(Organisation::timezone())->toDateString();
        $counts = $job->billing_type === 'fixed_fee' ? null : array_map(fn ($query) => $query->count(), $billing->eligible($job, $cutoff));

        return view('invoices.create', compact('job', 'cutoff', 'counts'));
    }

    public function store(Request $request, WorkJob $job, InvoiceBilling $billing)
    {
        $this->authorizeBilling($request);
        $data = $request->validate($this->dateRules() + [
            'request_key' => 'required|uuid',
            'cutoff_date' => ($job->billing_type === 'fixed_fee' ? 'nullable' : 'required').'|date_format:Y-m-d',
            'milestone' => ($job->billing_type === 'fixed_fee' ? 'required' : 'nullable').'|string|max:255',
            'amount' => ($job->billing_type === 'fixed_fee' ? 'required' : 'nullable').'|numeric|decimal:0,2|between:0.01,9999999999.99',
        ]);
        $invoice = $billing->create($job, $request->user(), $data);

        return redirect()->route('invoices.show', $invoice)->with('notice', 'Draft invoice created.');
    }

    public function batch(Request $request, InvoiceBilling $billing)
    {
        $this->authorizeBilling($request);
        $data = $request->validate($this->dateRules() + [
            'month' => 'required|date_format:Y-m',
            'job_ids' => 'required|array|min:1|max:100',
            'job_ids.*' => 'required|integer|distinct',
        ]);
        $jobs = WorkJob::where('billing_type', 'time_and_materials')->whereKey($data['job_ids'])->orderBy('id')->get();
        abort_unless($jobs->count() === count($data['job_ids']), 404);
        $data['cutoff_date'] = CarbonImmutable::createFromFormat('!Y-m', $data['month'])->endOfMonth()->toDateString();
        $result = DB::transaction(function () use ($jobs, $data, $request, $billing) {
            $created = 0;
            foreach ($jobs as $job) {
                [$time, $expenses] = $billing->eligible($job, $data['cutoff_date']);
                if (! $time->exists() && ! $expenses->exists()) {
                    continue;
                }

                $billing->create($job, $request->user(), $data + ['request_key' => (string) Str::uuid()]);
                $created++;
            }

            return $created;
        }, 3);

        return redirect()->route('invoices.index')->with('notice', $result.' draft invoices created.');
    }

    public function show(Request $request, Invoice $invoice)
    {
        $this->authorizeBilling($request);
        $invoice->load('items', 'job', 'payments');

        return view('invoices.show', compact('invoice'));
    }

    public function export(Request $request, Invoice $invoice, string $format, TableExport $export, InvoiceDocument $document)
    {
        $this->authorizeBilling($request);
        if ($format !== 'csv') {
            return $document->download($invoice, $format);
        }
        $invoice->load('items');
        $money = fn ($cents) => number_format($cents / 100, 2, '.', '');
        $rows = $invoice->items->map(fn ($item) => [$item->description, $money($item->amount_cents), $item->gst_rate.'%'])->all();
        foreach ($invoice->totals() as $label => $amount) {
            $rows[] = [ucfirst($label), $money($amount), ''];
        }

        $details = array_values(array_filter([
            $invoice->organisation_name,
            $invoice->organisation_abn ? 'ABN '.substr($invoice->organisation_abn, 0, 2).' '.trim(chunk_split(substr($invoice->organisation_abn, 2), 3, ' ')) : null,
            $invoice->organisation_address,
            'Bill to '.$invoice->client_name,
            'Invoice number '.$invoice->number(),
            'Issued '.$invoice->invoice_date->toDateString().' · Due '.$invoice->due_date->toDateString().' · '.ucfirst($invoice->status),
            $invoice->totals()['gst'] > 0 ? 'Total price includes GST of $'.$money($invoice->totals()['gst']).'.' : null,
        ]));

        return $export->download($format, $invoice->number(), $invoice->title().' '.$invoice->number(),
            ['Description', 'Amount ex GST (AUD)', 'GST rate'], $rows, $details, 'invoice');
    }

    /** The invoice as a PDF shown in the browser, to check it before sending. */
    public function preview(Request $request, Invoice $invoice, InvoiceDocument $document)
    {
        $this->authorizeBilling($request);

        return $document->download($invoice, 'pdf', true)->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function tax(Request $request, Invoice $invoice)
    {
        $this->authorizeBilling($request);
        $data = $request->validate(['item_id' => 'required|integer', 'gst_rate' => 'required|in:0,10']);
        DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft', 409, 'Only draft invoices can be edited.');
            Organisation::assertUnlocked('period_lock_date', $locked->invoice_date->toDateString(), 'gst_rate', 'Invoices dated');
            $locked->items()->findOrFail($data['item_id'])->update(['gst_rate' => $data['gst_rate']]);
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('notice', 'GST setting updated.');
    }

    public function transition(Request $request, Invoice $invoice)
    {
        $this->authorizeBilling($request);
        $data = $request->validate(['decision' => 'required|in:approved,paid,void']);
        DB::transaction(function () use ($request, $invoice, $data) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $changes = match ([$locked->status, $data['decision']]) {
                ['draft', 'approved'] => ['approved_by' => $request->user()->id, 'approved_at' => now()],
                // Marking paid records a payment for whatever is still owed, so the balance and payments agree.
                ['approved', 'paid'] => ['paid_at' => Organisation::today()],
                // An issued invoice keeps its number when voided; its time and expenses return to unbilled.
                ['draft', 'void'], ['approved', 'void'] => ['voided_at' => now()],
                default => abort(409, $locked->status === 'paid' && $data['decision'] === 'void'
                    ? 'Remove its payments before voiding a paid invoice.' : 'That invoice transition is unavailable.'),
            };
            if (in_array($data['decision'], ['approved', 'void'], true)) {
                Organisation::assertUnlocked('period_lock_date', $locked->invoice_date->toDateString(), 'decision', 'Invoices dated');
            }
            if ($data['decision'] === 'void' && $locked->payments()->exists()) {
                abort(409, 'Remove its payments before voiding this invoice.');
            }
            if ($data['decision'] === 'paid' && ($balance = $locked->load('items', 'payments')->balanceCents()) > 0) {
                $locked->payments()->create(['paid_on' => Organisation::today(), 'amount_cents' => $balance, 'reference' => 'Marked paid']);
            }
            $locked->update($changes + ['status' => $data['decision']]);
            // Optionally move the job on once it has been invoiced.
            if ($data['decision'] === 'approved' && ($state = Organisation::option('invoiced_job_state')) && $locked->job) {
                $locked->job->update(['state' => $state]);
            }

            if ($data['decision'] === 'void') {
                TimesheetEntry::where('invoice_id', $locked->id)->update(['invoice_id' => null]);
                JobExpense::where('invoice_id', $locked->id)->update(['invoice_id' => null]);
            }
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('notice', 'Invoice updated.');
    }

    public function addPayment(Request $request, Invoice $invoice)
    {
        $this->authorizeBilling($request);
        $data = $request->validate([
            'paid_on' => 'required|date_format:Y-m-d|before_or_equal:'.Organisation::today(),
            'amount' => 'required|numeric|decimal:0,2|between:0.01,9999999999.99',
            'reference' => 'nullable|string|max:255',
        ]);
        $settled = DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail()->load('items', 'payments');
            abort_unless($locked->status === 'approved', 409, 'Record payments against approved, unpaid invoices.');
            $cents = (int) round((float) $data['amount'] * 100);
            $balance = $locked->balanceCents();
            if ($cents > $balance) {
                throw ValidationException::withMessages(['amount' => 'That is more than the $'.number_format($balance / 100, 2).' still owing.']);
            }
            $locked->payments()->create(['paid_on' => $data['paid_on'], 'amount_cents' => $cents, 'reference' => $data['reference'] ?? null]);
            if ($cents === $balance) {
                $locked->update(['status' => 'paid', 'paid_at' => $data['paid_on']]);
            }

            return $cents === $balance;
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('notice', $settled ? 'Payment recorded. The invoice is paid.' : 'Payment recorded.');
    }

    public function deletePayment(Request $request, Invoice $invoice, InvoicePayment $payment)
    {
        $this->authorizeBilling($request);
        abort_unless($payment->invoice_id === $invoice->id, 404);
        DB::transaction(function () use ($invoice, $payment) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['approved', 'paid'], true), 409, 'Payments on this invoice cannot be changed.');
            $payment->delete();
            if ($locked->status === 'paid') {
                $locked->update(['status' => 'approved', 'paid_at' => null]);
            }
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('notice', 'Payment removed.');
    }

    private function dateRules(): array
    {
        return [
            'invoice_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:invoice_date',
            'gst_rate' => 'required|in:0,10',
        ];
    }

    private function authorizeBilling(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
