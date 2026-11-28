<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use App\Models\Concerns\HasCustomFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class WorkJob extends Model
{
    use BelongsToInstallationOrganisation, HasCustomFields;

    protected $fillable = ['job_number', 'client_id', 'manager_id', 'name', 'location', 'billing_type', 'budget_hours', 'budget_amount', 'hours_used', 'timesheet_budget_from', 'state', 'show_on_dashboard',
        'description', 'client_order_number', 'category', 'start_date', 'due_date', 'completed_at', 'contact_id', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'start_date' => 'immutable_date', 'due_date' => 'immutable_date', 'completed_at' => 'immutable_datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientContact::class, 'contact_id');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'job_staff')->withPivot('custom_rate')->withTimestamps()->orderBy('name');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(JobStatusUpdate::class);
    }

    public function jobTasks(): HasMany
    {
        return $this->hasMany(JobTask::class);
    }

    public function latestUpdate(): HasOne
    {
        return $this->hasOne(JobStatusUpdate::class)->ofMany(['created_at' => 'max', 'id' => 'max']);
    }

    public function scopeWithBudgetHours(Builder $query): Builder
    {
        return $query->addSelect(['approved_budget_hours' => self::approvedHoursQuery()]);
    }

    public function scopeOverHoursBudget(Builder $query): Builder
    {
        $approved = self::approvedHoursQuery();

        return $query->where('budget_hours', '>', 0)->whereRaw(
            'ROUND(work_jobs.hours_used + COALESCE(('.$approved->toSql().'), 0), 2) > work_jobs.budget_hours',
            $approved->getBindings(),
        );
    }

    public function countedTimesheetHours(): float
    {
        if ($this->timesheet_budget_from === null) {
            return 0;
        }

        if (array_key_exists('approved_budget_hours', $this->getAttributes())) {
            return round((float) $this->approved_budget_hours, 2);
        }

        return round((float) self::query()->withBudgetHours()->findOrFail($this->id)->approved_budget_hours, 2);
    }

    public function budgetHoursUsed(): float
    {
        return round((float) $this->hours_used + $this->countedTimesheetHours(), 2);
    }

    public function budgetPercent(): ?int
    {
        return $this->budget_hours > 0 ? (int) round($this->budgetHoursUsed() / $this->budget_hours * 100) : null;
    }

    private static function approvedHoursQuery(): QueryBuilder
    {
        return DB::table('timesheet_entries')
            ->join('job_tasks', 'job_tasks.id', '=', 'timesheet_entries.job_task_id')
            ->join('timesheet_weeks', 'timesheet_weeks.id', '=', 'timesheet_entries.timesheet_week_id')
            ->selectRaw('SUM(timesheet_entries.hours)')
            ->whereColumn('job_tasks.work_job_id', 'work_jobs.id')
            ->whereColumn('timesheet_weeks.organisation_id', 'work_jobs.organisation_id')
            ->where('timesheet_weeks.status', 'approved')
            ->whereColumn('timesheet_entries.entry_date', '>=', 'work_jobs.timesheet_budget_from');
    }
}
