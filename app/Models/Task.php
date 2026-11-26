<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    protected $fillable = ['name', 'default_billable_rate', 'is_billable', 'is_active'];

    protected function casts(): array
    {
        return ['default_billable_rate' => 'decimal:2', 'is_billable' => 'boolean', 'is_active' => 'boolean'];
    }
}
