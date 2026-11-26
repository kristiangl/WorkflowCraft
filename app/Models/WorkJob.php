<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkJob extends Model
{
    protected $fillable = ['job_number', 'client_id', 'manager_id', 'name', 'location', 'billing_type', 'budget_hours', 'budget_amount', 'hours_used', 'state', 'show_on_dashboard'];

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

    public function budgetPercent(): ?int
    {
        return $this->budget_hours > 0 ? (int) round($this->hours_used / $this->budget_hours * 100) : null;
    }
}
