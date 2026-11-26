<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobTask extends Model
{
    protected $fillable = ['task_id', 'label', 'estimated_hours', 'override_billable_rate', 'is_complete'];

    protected function casts(): array
    {
        return ['estimated_hours' => 'decimal:2', 'override_billable_rate' => 'decimal:2', 'is_complete' => 'boolean'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function effectiveBillableRate(): string
    {
        if (! $this->task->is_billable) {
            return '0.00';
        }

        return $this->override_billable_rate ?? $this->task->default_billable_rate;
    }
}
