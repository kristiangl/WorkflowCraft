<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['timesheet_entry_id', 'job_expense_id', 'description', 'amount_cents', 'gst_rate',
        'kind', 'job_task_id', 'minutes', 'quantity', 'unit_cents', 'note'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'gst_rate' => 'integer', 'minutes' => 'integer', 'unit_cents' => 'integer'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(TimesheetEntry::class, 'timesheet_entry_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(JobExpense::class, 'job_expense_id');
    }

    public function jobTask(): BelongsTo
    {
        return $this->belongsTo(JobTask::class);
    }

    /** time, cost or task (fixed amounts and imported task lines), including lines saved before kinds existed. */
    public function lineKind(): string
    {
        return $this->kind ?? match (true) {
            $this->timesheet_entry_id !== null => 'time',
            $this->job_expense_id !== null => 'cost',
            default => 'task',
        };
    }
}
