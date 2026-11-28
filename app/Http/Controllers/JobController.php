<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkJob;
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
        $invoices = request()->user()->canManageJobs()
            ? $job->invoices()->with('items', 'payments', 'job')->orderByDesc('invoice_date')->orderByDesc('id')->paginate(10, ['*'], 'invoices')
            : collect();

        return view('job', [
            'job' => $job,
            'updates' => $updates,
            'invoices' => $invoices,
            'statuses' => self::STATUSES,
            'catalogue' => request()->user()->canManageJobs() ? Task::where('is_active', true)->orderBy('name')->get() : collect(),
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
        ]);
    }

    private function save(Request $request, WorkJob $job): WorkJob
    {
        $data = $request->validate([
            'job_number' => ['required', 'string', 'max:50', Rule::unique('work_jobs')->where('organisation_id', Organisation::currentId())->ignore($job)],
            'name' => ['required', 'string', 'max:255'],
            'client' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'manager_id' => ['nullable', Rule::in(User::inCurrentOrganisation()->where('is_active', true)->pluck('id'))],
            'billing_type' => ['required', Rule::in(['time_and_materials', 'fixed_fee'])],
            'state' => ['required', Rule::in(['active', 'on_hold', 'completed', 'cancelled'])],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'budget_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'hours_used' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'timesheet_budget_from' => ['nullable', 'date_format:Y-m-d'],
            'show_on_dashboard' => ['required', 'boolean'],
        ]);

        return DB::transaction(function () use ($job, $data) {
            $data['client_id'] = Client::firstOrCreate(['name' => $data['client']])->id;
            unset($data['client']);
            $job->fill($data)->save();

            return $job;
        });
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
