<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToInstallationOrganisation;

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'work_job_id', 'created_by', 'request_key', 'client_name', 'organisation_name',
        'mode', 'status', 'cutoff_date', 'invoice_date', 'due_date', 'approved_by',
        'approved_at', 'paid_at', 'voided_at',
    ];

    protected function casts(): array
    {
        return ['cutoff_date' => 'immutable_date', 'invoice_date' => 'immutable_date', 'due_date' => 'immutable_date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(WorkJob::class, 'work_job_id');
    }

    public function number(): string
    {
        return 'INV-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function totals(): array
    {
        $subtotal = (int) $this->items->sum('amount_cents');
        $taxable = (int) $this->items->where('gst_rate', 10)->sum('amount_cents');
        $tax = intdiv($taxable + 5, 10);

        return ['subtotal' => $subtotal, 'gst' => $tax, 'total' => $subtotal + $tax];
    }
}
