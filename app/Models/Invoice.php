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
        'mode', 'status', 'number', 'organisation_abn', 'organisation_address', 'cutoff_date', 'invoice_date', 'due_date', 'approved_by',
        'approved_at', 'paid_at', 'voided_at', 'reference', 'description', 'gst_cents',
    ];

    protected function casts(): array
    {
        return ['cutoff_date' => 'immutable_date', 'invoice_date' => 'immutable_date', 'due_date' => 'immutable_date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function balanceCents(): int
    {
        return $this->status === 'void' ? 0 : $this->totals()['total'] - (int) $this->payments->sum('amount_cents');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(WorkJob::class, 'work_job_id');
    }

    public function number(): string
    {
        return $this->reference ?? 'INV-'.str_pad((string) ($this->number ?? $this->id), 6, '0', STR_PAD_LEFT);
    }

    /** Australian GST: a document showing GST must be titled a tax invoice. */
    public function title(): string
    {
        return $this->totals()['gst'] > 0 ? 'Tax invoice' : 'Invoice';
    }

    public function totals(): array
    {
        $subtotal = (int) $this->items->sum('amount_cents');
        $taxable = (int) $this->items->where('gst_rate', 10)->sum('amount_cents');
        $tax = $this->gst_cents ?? intdiv($taxable + ($taxable >= 0 ? 5 : -5), 10);

        return ['subtotal' => $subtotal, 'gst' => $tax, 'total' => $subtotal + $tax];
    }
}
