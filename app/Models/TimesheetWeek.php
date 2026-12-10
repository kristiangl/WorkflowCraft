<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimesheetWeek extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['user_id', 'week_start', 'days', 'organisation_id', 'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $attributes = ['status' => 'draft', 'days' => 7];

    protected function casts(): array
    {
        return ['week_start' => 'immutable_date', 'days' => 'integer', 'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }

    public function setWeekStartAttribute(string $date): void
    {
        $this->attributes['week_start'] = $date;
    }

    public function weekEnd(): \Carbon\CarbonImmutable
    {
        return $this->week_start->addDays($this->days - 1);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }
}
