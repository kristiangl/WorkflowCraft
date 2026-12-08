<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganisationMembership extends Model
{
    public const ROLES = ['admin', 'manager', 'staff'];

    protected $fillable = ['organisation_id', 'role', 'base_pay_rate', 'accepted_at', 'suspended_at', 'default_task_id'];

    protected function casts(): array
    {
        return ['base_pay_rate' => 'decimal:2', 'accepted_at' => 'immutable_datetime', 'suspended_at' => 'immutable_datetime'];
    }

    public function scopeAccepted(Builder $query): Builder
    {
        return $query->whereNotNull('accepted_at');
    }

    /** Accepted memberships that still grant access to the organisation. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('accepted_at')->whereNull('suspended_at');
    }

    public function isReviewer(): bool
    {
        return in_array($this->role, ['admin', 'manager'], true);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
