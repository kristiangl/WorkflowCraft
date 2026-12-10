<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimesheetEntry extends Model
{
    protected $fillable = ['job_task_id', 'entry_date', 'hours', 'notes', 'is_billable', 'pay_rate', 'billable_rate', 'multiplier', 'multiply_billable', 'is_ordinary', 'calendar_event', 'import_source'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'immutable_date', 'hours' => 'decimal:2', 'pay_rate' => 'decimal:2',
            'billable_rate' => 'decimal:2', 'multiplier' => 'decimal:2', 'is_billable' => 'boolean',
            'multiply_billable' => 'boolean', 'is_ordinary' => 'boolean',
        ];
    }

    public function setEntryDateAttribute(string $date): void
    {
        $this->attributes['entry_date'] = $date;
    }

    public function week(): BelongsTo
    {
        return $this->belongsTo(TimesheetWeek::class, 'timesheet_week_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(JobTask::class, 'job_task_id');
    }

    public function labourCost(): string
    {
        return $this->amount($this->pay_rate, $this->multiplier);
    }

    public function chargeOut(): string
    {
        return $this->is_billable ? $this->amount($this->billable_rate, $this->multiply_billable ? $this->multiplier : '1') : '0.00';
    }

    private function amount(string $rate, string $multiplier): string
    {
        return (string) BigDecimal::of($this->hours)->multipliedBy($rate)->multipliedBy($multiplier)->toScale(2, RoundingMode::HalfUp);
    }
}
