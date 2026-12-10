<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'staff_name', 'worked_hours', 'ordinary_hours', 'paid_leave_hours', 'gross_amount', 'earnings', 'ote_amount',
        'tax_amount', 'tax_calculated', 'tax_basis', 'net_amount', 'super_rate', 'super_amount', 'super_fund', 'leave',
    ];

    protected function casts(): array
    {
        $money = array_fill_keys(['worked_hours', 'ordinary_hours', 'paid_leave_hours', 'gross_amount', 'ote_amount', 'tax_amount', 'tax_calculated', 'net_amount', 'super_rate', 'super_amount'], 'decimal:2');

        return $money + ['earnings' => 'array', 'leave' => 'array'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Totals for the financial year (1 July to 30 June) up to and including this pay, by payment date.
     *
     * @return array{gross: float, tax: float, net: float, super: float}
     */
    public function yearToDate(): array
    {
        $paid = $this->period->paidOn();
        $yearStart = ($paid->month >= 7 ? $paid->year : $paid->year - 1).'-07-01';
        $lines = self::where('user_id', $this->user_id)->whereHas('period', fn ($query) => $query->whereNotNull('locked_at')
            ->whereRaw('COALESCE(payment_date, end_date) >= ?', [$yearStart])->whereRaw('COALESCE(payment_date, end_date) <= ?', [$paid->toDateString()]))->get();

        return [
            'gross' => (float) $lines->sum('gross_amount'), 'tax' => (float) $lines->sum('tax_amount'),
            'net' => (float) $lines->sum(fn ($line) => $line->net_amount ?? $line->gross_amount), 'super' => (float) $lines->sum('super_amount'),
        ];
    }
}
