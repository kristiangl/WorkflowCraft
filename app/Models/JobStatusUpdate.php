<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobStatusUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'status_label', 'note'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
