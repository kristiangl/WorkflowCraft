<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobTaskAllocation extends Model
{
    protected $fillable = ['job_task_id', 'user_id', 'allocated_minutes'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
