<?php

namespace App\Livewire;

use App\Http\Controllers\JobController;
use App\Models\WorkJob;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class JobBoard extends Component
{
    use WithPagination;

    #[Locked]
    public bool $directory = false;

    #[Locked]
    public bool $wallboard = false;

    /** Shown on an office screen without a signed-in account: no live polling or links into the app. */
    #[Locked]
    public bool $public = false;

    public string $search = '';

    public string $filter = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $base = WorkJob::query()->unless($this->directory, fn ($query) => $query
            ->where('show_on_dashboard', true)->whereIn('state', ['active', 'on_hold']));
        $search = '%'.trim($this->search).'%';
        $jobs = (clone $base)->withBudgetHours()->with(['client', 'manager', 'latestUpdate'])
            ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', $search)
                ->orWhere('job_number', 'like', $search)
                ->orWhere('location', 'like', $search)
                ->orWhereHas('client', fn ($client) => $client->where('name', 'like', $search))))
            ->when(array_key_exists($this->filter, JobController::STATUSES), fn ($query) => $query
                ->whereHas('latestUpdate', fn ($status) => $status->where('status_label', $this->filter)))
            ->orderByDesc('job_number');

        return view('livewire.job-board', [
            'jobs' => $this->wallboard ? $jobs->get() : $jobs->paginate(10),
            'statuses' => JobController::STATUSES,
            'metrics' => [
                'Active jobs' => (clone $base)->where('state', 'active')->count(),
                'Waiting on client' => (clone $base)->whereHas('latestUpdate', fn ($query) => $query->where('status_label', 'Waiting on client'))->count(),
                'Ready to invoice' => (clone $base)->whereHas('latestUpdate', fn ($query) => $query->where('status_label', 'Ready to invoice'))->count(),
                'Over budget' => (clone $base)->overHoursBudget()->count(),
            ],
        ]);
    }
}
