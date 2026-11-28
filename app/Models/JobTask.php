<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobTask extends Model
{
    protected $fillable = ['task_id', 'label', 'description', 'estimated_hours', 'override_billable_rate', 'is_complete', 'is_billable'];

    protected function casts(): array
    {
        return ['estimated_hours' => 'decimal:2', 'override_billable_rate' => 'decimal:2', 'is_complete' => 'boolean', 'is_billable' => 'boolean'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(WorkJob::class, 'work_job_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(JobTaskAllocation::class);
    }

    public function billable(): bool
    {
        return $this->is_billable && $this->task->is_billable;
    }

    public function effectiveBillableRate(): string
    {
        if (! $this->billable()) {
            return '0.00';
        }

        return $this->override_billable_rate ?? $this->task->default_billable_rate;
    }
}
