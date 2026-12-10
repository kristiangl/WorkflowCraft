<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Organisation extends Model
{
    public const DEFAULT_ID = 1;

    public const DEFAULT_TIMEZONE = 'Australia/Perth';

    protected $fillable = ['name', 'abn', 'address', 'timezone', 'payment_instructions', 'settings'];

    /** Organisation settings and their defaults. */
    public const SETTINGS = [
        'invoice_prefix' => 'INV-', 'invoice_pad' => 6, 'invoice_next' => null,
        'job_auto' => false, 'job_prefix' => '', 'job_pad' => 0, 'job_next' => null,
        'payment_term_days' => 14, 'payment_term_rule' => 'after_invoice', 'payment_advice_heading' => 'How to pay',
        'timesheet_notes' => 'none', 'invoiced_job_state' => '', 'cost_markup' => 0,
        'time_rounding' => 0, 'time_format' => 'decimal', 'future_time' => true, 'timesheet_period' => 'weekly', 'timesheet_anchor' => null, 'self_review' => false, 'time_cutover' => null, 'full_time_hours_per_day' => 7.6, 'super_rate' => 12,
        'wip_lock_date' => null, 'period_lock_date' => null, 'require_two_factor' => false,
        // Which layout invoice PDFs use: built_in (the standard layout), designed (the in-app layout builder) or word (the uploaded Word template).
        'invoice_pdf_layout' => 'built_in', 'soffice_path' => null, 'remember_days' => 30,
        'wallboard_enabled' => false, 'wallboard_password' => null, 'wallboard_refresh' => 5,
    ];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::SETTINGS[$key];
    }

    /** A setting of the organisation the request is working in. */
    public static function option(string $key): mixed
    {
        $membership = request()->attributes->get('organisation_membership');
        $organisation = $membership?->organisation ?? self::find(self::currentId());

        return $organisation?->setting($key) ?? self::SETTINGS[$key];
    }

    /** The due date for an invoice dated $date under the organisation's payment terms. */
    public static function dueDateFor(\DateTimeInterface|string $date): string
    {
        $date = \Carbon\CarbonImmutable::parse($date);
        $days = max(0, (int) self::option('payment_term_days'));

        $due = match (self::option('payment_term_rule')) {
            'following_month' => $date->addMonthNoOverflow()->startOfMonth()->addDays(max(1, $days) - 1)->min($date->addMonthNoOverflow()->endOfMonth()),
            'current_month' => $date->startOfMonth()->addDays(max(1, $days) - 1)->min($date->endOfMonth())->max($date),
            'after_month_end' => $date->endOfMonth()->addDays($days),
            default => $date->addDays($days),
        };

        return $due->toDateString();
    }

    /** Minutes shown as 1.50 or 1:30, following the organisation's time format. */
    public static function formatMinutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }
        if (self::option('time_format') === 'clock') {
            $sign = $minutes < 0 ? '-' : '';
            $minutes = abs($minutes);

            return $sign.intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
        }

        return number_format($minutes / 60, 2);
    }

    /** Throw a validation error when $date is on or before the named lock date. */
    public static function assertUnlocked(string $lock, ?string $date, string $field, string $what): void
    {
        $locked = self::option($lock);
        if ($locked && $date && substr($date, 0, 10) <= $locked) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => "{$what} on or before ".\Carbon\CarbonImmutable::parse($locked)->format('j M Y').' are locked.']);
        }
    }

    private static ?int $acting = null;

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public static function currentId(): int
    {
        $id = request()->attributes->get('organisation_membership')?->organisation_id ?? self::$acting;
        if ($id === null) {
            throw new LogicException('No organisation is selected. Use Organisation::actingAs() outside a signed-in request.');
        }

        return $id;
    }

    /**
     * Run code for an explicit organisation, such as console commands and seeders.
     */
    public static function actingAs(int $id, callable $callback): mixed
    {
        $previous = self::$acting;
        self::$acting = $id;
        try {
            return $callback();
        } finally {
            self::$acting = $previous;
        }
    }

    public static function useByDefault(?int $id): void
    {
        self::$acting = $id;
    }

    public static function current(): self
    {
        return self::findOrFail(self::currentId());
    }

    public static function installation(): self
    {
        return self::findOrFail(self::DEFAULT_ID);
    }

    public static function timezone(): string
    {
        $membership = request()->attributes->get('organisation_membership');
        $timezone = $membership?->organisation?->timezone;
        if ($timezone === null && ($membership || self::$acting !== null)) {
            $timezone = self::whereKey(self::currentId())->value('timezone');
        }

        return $timezone ?: self::DEFAULT_TIMEZONE;
    }

    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }
}
