<?php

namespace App\Http\Controllers;

use App\Models\JobTask;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\WorkJob;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManagement($request);

        return view('tasks', ['tasks' => Task::orderBy('name')->paginate(20)]);
    }

    public function save(Request $request, ?Task $task = null)
    {
        $this->authorizeManagement($request);
        $task ??= new Task;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('tasks')->where('organisation_id', Organisation::currentId())->ignore($task)],
            'default_billable_rate' => ['required', 'numeric', 'between:0,99999999.99', 'decimal:0,2'],
            'is_billable' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
        $task->fill($data)->save();

        return redirect()->route('tasks.index')->with('notice', 'Catalogue task saved.');
    }

    public function attach(Request $request, WorkJob $job)
    {
        $this->authorizeManagement($request);
        $data = $request->validate($this->assignmentRules() + [
            'task_id' => ['required', Rule::exists('tasks', 'id')->where('is_active', true)->where('organisation_id', Organisation::currentId())],
        ]);
        $job->jobTasks()->create($data);

        return redirect(route('jobs.show', $job).'#tasks')->with('notice', 'Task added to the job.');
    }

    public function updateAssignment(Request $request, WorkJob $job, JobTask $jobTask)
    {
        $this->authorizeManagement($request);
        $data = $request->validate($this->assignmentRules() + ['is_complete' => ['required', 'boolean'], 'is_billable' => ['sometimes', 'boolean']]);
        $jobTask->update($data);

        return redirect(route('jobs.show', $job).'#tasks')->with('notice', 'Job task saved.');
    }

    private function assignmentRules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:255'],
            'estimated_hours' => ['nullable', 'numeric', 'between:0,99999999.99', 'decimal:0,2'],
            'override_billable_rate' => ['nullable', 'numeric', 'between:0,99999999.99', 'decimal:0,2'],
        ];
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->canManageJobs(), 403);
    }
}
