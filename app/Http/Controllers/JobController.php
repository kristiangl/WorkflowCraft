<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Jobs\JobFinancials;
use App\Services\Jobs\JobTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class JobController extends Controller
{
    public const STATUSES = [
        'In progress' => 'blue',
        'Waiting on client' => 'amber',
        'Site visit' => 'purple',
        'Ready to invoice' => 'green',
    ];

    public function dashboard()
    {
        return view('dashboard', ['directory' => false, 'wallboard' => false]);
    }

    public function index()
    {
        return view('dashboard', ['directory' => true, 'wallboard' => false]);
    }

    public function wallboard()
    {
        return view('dashboard', ['directory' => false, 'wallboard' => true]);
    }

    public function create(Request $request)
    {
        $this->authorizeManagement($request);

        return $this->form(new WorkJob);
    }

    public function edit(Request $request, WorkJob $job)
    {
        $this->authorizeManagement($request);

        return $this->form($job);
    }

    public function show(WorkJob $job)
    {
        $job = WorkJob::withBudgetHours()->with(['client', 'manager', 'latestUpdate', 'jobTasks.task', 'contact', 'staff', 'customFieldValues'])->findOrFail($job->id);
        $updates = $job->updates()->with('author')->latest()->orderByDesc('id')->paginate(12);

        return view('job', [
            'job' => $job,
            'updates' => $updates,
            'statuses' => self::STATUSES,
            'catalogue' => request()->user()->canManageJobs() ? Task::where('is_active', true)->orderBy('name')->get() : collect(),
        ]);
    }

    public function time(Request $request, WorkJob $job, JobTime $time)
    {
        $this->authorizeManagement($request);
        $filters = $this->timeFilters($request);
        $query = $time->query($job, $filters);
        $totals = (clone $query)->selectRaw('COUNT(*) as entries, COALESCE(SUM(minutes), 0) as minutes,
            COALESCE(SUM(CASE WHEN is_billable THEN minutes ELSE 0 END), 0) as billable_minutes')->first();
        $rows = $time->sorted($query, $filters['sort'] ?? null, $filters['direction'] ?? null)->paginate(50)->withQueryString();
        $job->load('jobTasks.task');

        return view('jobs.time', [
            'job' => $job, 'rows' => $rows, 'totals' => $totals, 'filters' => $filters, 'columns' => JobTime::COLUMNS,
            'staff' => \App\Models\User::everInCurrentOrganisation()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function timeExport(Request $request, WorkJob $job, JobTime $time, \App\Services\TableExport $export)
    {
        $this->authorizeManagement($request);
        $filters = $this->timeFilters($request);
        $rows = $time->sorted($time->query($job, $filters), $filters['sort'] ?? null, $filters['direction'] ?? null)->limit(50000)->get()
            ->map(fn ($row) => [$row->entry_date, $row->staff, $row->task.($row->label ? ' · '.$row->label : ''), number_format($row->minutes / 60, 2, '.', ''),
                $row->is_billable ? 'Yes' : 'No', $row->source === 'imported' ? 'Imported' : ucfirst($row->status),
                $row->invoice_reference ?? ($row->invoice_number ? 'INV-'.str_pad((string) $row->invoice_number, 6, '0', STR_PAD_LEFT) : ''), $row->notes])->all();

        return $export->download('csv', 'job-'.$job->job_number.'-time', 'Time', ['Date', 'Staff', 'Task', 'Hours', 'Billable', 'Status', 'Invoice', 'Note'], $rows);
    }

    public function financials(Request $request, WorkJob $job, JobFinancials $financials)
    {
        $this->authorizeManagement($request);
        $invoices = $job->invoices()->with('items', 'payments', 'job')->orderByDesc('invoice_date')->orderByDesc('id')->paginate(15);

        return view('jobs.financials', ['job' => $job->load('client'), 'money' => $financials->build($job), 'invoices' => $invoices]);
    }

    private function timeFilters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'task' => 'nullable|integer', 'staff' => 'nullable|integer', 'source' => 'nullable|in:timesheet,imported',
            'billable' => 'nullable|in:0,1', 'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:date,staff,task,time', 'direction' => 'nullable|in:asc,desc',
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $job = $this->save($request, new WorkJob);

        return redirect()->route('jobs.show', $job)->with('notice', 'Job created.');
    }

    public function update(Request $request, WorkJob $job)
    {
        $this->authorizeManagement($request);
        $this->save($request, $job);

        return redirect()->route('jobs.show', $job)->with('notice', 'Job updated.');
    }

    public function postUpdate(Request $request, WorkJob $job)
    {
        abort_unless($request->user()->is_active, 403);
        $validator = Validator::make($request->all(), [
            'status_label' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'note' => ['required', 'string', 'max:2000'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('jobs.show', $job)->withErrors($validator)->withInput();
        }

        $job->updates()->create($validator->validated() + ['user_id' => $request->user()->id]);

        return redirect()->route('jobs.show', $job)->with('notice', 'Status update posted.');
    }

    private function form(WorkJob $job)
    {
        return view('job-form', [
            'job' => $job->load('client'),
            'managers' => User::inCurrentOrganisation()->where('is_active', true)->orderBy('name')->get(),
            'clients' => Client::orderBy('name')->pluck('name'),
            'contacts' => $job->client ? $job->client->contacts : collect(),
            'categories' => WorkJob::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    private function save(Request $request, WorkJob $job): WorkJob
    {
        $data = $request->validate([
            'job_number' => [$job->exists || ! Organisation::option('job_auto') ? 'required' : 'nullable', 'string', 'max:50',
                Rule::unique('work_jobs')->where('organisation_id', Organisation::currentId())->ignore($job)],
            'name' => ['required', 'string', 'max:255'],
            'client' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'manager_id' => ['nullable', Rule::in(User::inCurrentOrganisation()->where('is_active', true)->pluck('id'))],
            'description' => ['nullable', 'string', 'max:20000'],
            'client_order_number' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'contact_id' => ['nullable', 'integer'],
            'billing_type' => ['required', Rule::in(['time_and_materials', 'fixed_fee'])],
            'state' => ['required', Rule::in(['active', 'on_hold', 'completed', 'cancelled'])],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'budget_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'hours_used' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'timesheet_budget_from' => ['nullable', 'date_format:Y-m-d'],
            'show_on_dashboard' => ['required', 'boolean'],
        ]);

        return DB::transaction(function () use ($job, $data) {
            if (! $job->exists && blank($data['job_number'] ?? null)) {
                $data['job_number'] = $this->nextJobNumber();
            }
            $client = Client::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['client']))])->first() ?? Client::create(['name' => trim($data['client'])]);
            $data['client_id'] = $client->id;
            unset($data['client']);
            // A contact must belong to the job's client.
            if (! empty($data['contact_id']) && ! $client->contacts()->whereKey($data['contact_id'])->exists()) {
                $data['contact_id'] = null;
            }
            $job->fill($data)->save();

            return $job;
        });
    }

    /** Issue the next automatic job number, skipping any already in use. */
    private function nextJobNumber(): string
    {
        $organisation = Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
        $next = (int) ($organisation->setting('job_next') ?? 1);
        do {
            $number = \App\Http\Controllers\SettingsController::format($organisation->setting('job_prefix'), (int) $organisation->setting('job_pad'), $next++);
        } while (WorkJob::where('job_number', $number)->exists());
        $organisation->settings = array_replace($organisation->settings ?? [], ['job_next' => $next]);
        $organisation->save();

        return $number;
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
