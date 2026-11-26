<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\TimesheetEntry;
use App\Models\WorkJob;
use App\Services\InvoiceBilling;
use App\Services\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeBilling($request);
        $invoices = Invoice::with('job')->latest('id')->paginate(25);
        $jobs = WorkJob::where('billing_type', 'time_and_materials')->orderBy('job_number')->get();

        return view('invoices.index', compact('invoices', 'jobs'));
    }

    public function create(Request $request, WorkJob $job, InvoiceBilling $billing)
    {
        $this->authorizeBilling($request);
        $data = $request->validate(['cutoff' => 'nullable|date_format:Y-m-d']);
        $cutoff = $data['cutoff'] ?? now('Australia/Perth')->toDateString();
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
        $invoice->load('items', 'job');

        return view('invoices.show', compact('invoice'));
    }

    public function export(Request $request, Invoice $invoice, string $format, TableExport $export)
    {
        $this->authorizeBilling($request);
        $invoice->load('items');
        $money = fn ($cents) => number_format($cents / 100, 2, '.', '');
        $rows = $invoice->items->map(fn ($item) => [$item->description, $money($item->amount_cents), $item->gst_rate.'%'])->all();
        foreach ($invoice->totals() as $label => $amount) {
            $rows[] = [ucfirst($label), $money($amount), ''];
        }

        return $export->download($format, $invoice->number(), 'Invoice summary '.$invoice->number(),
            ['Description', 'Amount (AUD)', 'GST rate'], $rows, [
                'From '.$invoice->organisation_name, 'To '.$invoice->client_name,
                'Issued '.$invoice->invoice_date->toDateString().' · Due '.$invoice->due_date->toDateString().' · '.ucfirst($invoice->status),
            ], 'invoice');
    }

    public function tax(Request $request, Invoice $invoice)
    {
        $this->authorizeBilling($request);
        $data = $request->validate(['item_id' => 'required|integer', 'gst_rate' => 'required|in:0,10']);
        DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft', 409, 'Only draft invoices can be edited.');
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
                ['approved', 'paid'] => ['paid_at' => now()],
                ['draft', 'void'] => ['voided_at' => now()],
                default => abort(409, 'That invoice transition is unavailable.'),
            };
            $locked->update($changes + ['status' => $data['decision']]);

            if ($data['decision'] === 'void') {
                TimesheetEntry::where('invoice_id', $locked->id)->update(['invoice_id' => null]);
                JobExpense::where('invoice_id', $locked->id)->update(['invoice_id' => null]);
            }
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('notice', 'Invoice updated.');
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
