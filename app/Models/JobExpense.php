<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobExpense extends Model
{
    use BelongsToInstallationOrganisation;

    protected $attributes = ['status' => 'submitted'];

    protected $fillable = [
        'work_job_id', 'user_id', 'expense_date', 'description', 'supplier', 'cost_amount', 'billable_amount',
        'is_billable', 'receipt_path', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'immutable_date', 'cost_amount' => 'decimal:2', 'billable_amount' => 'decimal:2',
            'is_billable' => 'boolean', 'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function setExpenseDateAttribute(string $date): void
    {
        $this->attributes['expense_date'] = $date;
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(WorkJob::class, 'work_job_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
