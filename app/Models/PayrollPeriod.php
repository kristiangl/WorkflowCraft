<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class PayrollPeriod extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['start_date', 'end_date', 'payment_date', 'locked_at', 'locked_by'];

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    /** The day staff were paid: the payment date, or the period end for runs locked before payment dates were kept. */
    public function paidOn(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse(substr((string) ($this->payment_date ?? $this->end_date), 0, 10));
    }

    /** Paid time and leave are part of a finished pay run, so they can't change; anything unpaid is paid in the next run. */
    public static function assertUnpaid(?int $payrollPeriodId, string $field = 'entry_date', string $what = 'This entry'): void
    {
        if ($payrollPeriodId !== null) {
            throw ValidationException::withMessages([$field => $what.' has been paid in a pay run, so it can’t be changed. Add a new entry instead; it will be paid in the next run.']);
        }
    }
}
