<?php

namespace App\Http\Controllers;

use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\WorkJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class JobExpenseController extends Controller
{
    public function index(Request $request, WorkJob $job)
    {
        $manager = $request->user()->canManageJobs();
        $expenses = JobExpense::where('work_job_id', $job->id)
            ->unless($manager, fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('author')->orderByDesc('expense_date')->orderByDesc('id')->paginate(20);

        return view('expenses.index', compact('expenses', 'job', 'manager'));
    }

    public function store(Request $request, WorkJob $job)
    {
        $data = $this->validateExpense($request);
        $receipt = $request->file('receipt');
        $path = null;
        if ($receipt) {
            $path = $receipt->store('expense-receipts/'.Organisation::currentId(), 'local');
            if (! $path) {
                throw new RuntimeException('The receipt could not be saved.');
            }
        }

        try {
            JobExpense::create($data + ['work_job_id' => $job->id, 'user_id' => $request->user()->id, 'receipt_path' => $path]);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return redirect()->route('jobs.expenses.index', $job)->with('notice', 'Expense submitted.');
    }

    public function resubmit(Request $request, WorkJob $job, JobExpense $expense)
    {
        $this->matchJob($job, $expense);
        abort_unless($expense->user_id === $request->user()->id, 404);
        $data = $this->validateExpense($request, false);
        $changed = JobExpense::whereKey($expense->id)->where('status', 'returned')->update($data + [
            'status' => 'submitted', 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
        ]);
        abort_unless($changed, 409, 'Only returned expenses are editable.');

        return redirect()->route('jobs.expenses.index', $job)->with('notice', 'Expense resubmitted.');
    }

    public function review(Request $request, WorkJob $job, JobExpense $expense)
    {
        $this->matchJob($job, $expense);
        abort_unless($request->user()->canManageJobs(), 403);
        abort_if($expense->user_id === $request->user()->id && ! $request->user()->maySelfReview(), 403,
            'Another manager or administrator needs to review your own expense.');
        $data = $request->validate([
            'decision' => 'required|in:approved,returned',
            'review_note' => 'required_if:decision,returned|nullable|string|max:2000',
        ]);
        $changed = JobExpense::whereKey($expense->id)->where('status', 'submitted')->update([
            'status' => $data['decision'], 'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
        ]);
        abort_unless($changed, 409, 'This expense is no longer awaiting review.');

        return redirect()->route('jobs.expenses.index', $job)->with('notice', 'Expense '.$data['decision'].'.');
    }

    public function receipt(Request $request, WorkJob $job, JobExpense $expense)
    {
        $this->matchJob($job, $expense);
        abort_unless($expense->user_id === $request->user()->id || $request->user()->canManageJobs(), 404);
        $disk = Storage::disk('local');
        abort_unless($expense->receipt_path && $disk->exists($expense->receipt_path), 404);

        return $disk->download($expense->receipt_path, 'receipt-'.pathinfo($expense->receipt_path, PATHINFO_BASENAME), [
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validateExpense(Request $request, bool $allowReceipt = true): array
    {
        $data = $request->validate([
            'expense_date' => 'required|date_format:Y-m-d|before_or_equal:'.now(Organisation::timezone())->toDateString(),
            'description' => 'required|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'cost_amount' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
            'billable_amount' => 'nullable|numeric|decimal:0,2|between:0,9999999999.99',
            'is_billable' => 'required|boolean',
            'receipt' => $allowReceipt ? 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png' : 'prohibited',
        ]);
        unset($data['receipt']);
        Organisation::assertUnlocked('wip_lock_date', $data['expense_date'], 'expense_date', 'Costs dated');
        if ($data['is_billable'] && ($data['billable_amount'] ?? null) === null) {
            // Charge the cost plus the organisation's markup when no charge-out amount is entered.
            $data['billable_amount'] = number_format((float) $data['cost_amount'] * (1 + (float) Organisation::option('cost_markup') / 100), 2, '.', '');
        }
        $data['billable_amount'] = $data['is_billable'] ? $data['billable_amount'] : '0.00';

        return $data;
    }

    private function matchJob(WorkJob $job, JobExpense $expense): void
    {
        abort_unless($expense->work_job_id === $job->id, 404);
    }
}
