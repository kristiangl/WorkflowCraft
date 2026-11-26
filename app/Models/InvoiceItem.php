<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['timesheet_entry_id', 'job_expense_id', 'description', 'amount_cents', 'gst_rate'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'gst_rate' => 'integer'];
    }
}
