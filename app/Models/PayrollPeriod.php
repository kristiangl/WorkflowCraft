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

    /** e.g. "1 Dec – 14 Dec 2026" */
    public function label(): string
    {
        $date = fn ($value) => \Carbon\CarbonImmutable::parse(substr((string) $value, 0, 10));

        return $date($this->start_date)->format('j M').' – '.$date($this->end_date)->format('j M Y');
    }

    /**
     * Whether a finalised run paid this person for a period covering this date. Runs can overlap and pay only some
     * people, so a date is only settled for the people a run actually paid.
     *
     * @return \Closure(int, string): bool
     */
    public static function paidCheck(): \Closure
    {
        $paid = self::whereNotNull('locked_at')->with('lines:id,payroll_period_id,user_id')->get(['id', 'start_date', 'end_date'])
            ->flatMap(fn ($period) => $period->lines->map(fn ($line) => [$line->user_id, substr((string) $period->start_date, 0, 10), substr((string) $period->end_date, 0, 10)]));

        return fn (int $user, string $date) => $paid->contains(fn ($run) => $run[0] === $user && $run[1] <= $date && $run[2] >= $date);
    }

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
