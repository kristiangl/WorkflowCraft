<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricalTimeEntry extends Model
{
    use BelongsToInstallationOrganisation;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['entry_date' => 'immutable_date', 'is_billable' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(JobTask::class, 'job_task_id');
    }
}
