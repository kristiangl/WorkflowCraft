<?php

namespace App\Services;

use App\Models\LeaveEntitlement;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\PayrollPeriod;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Services\Payroll\PaygWithholding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pay runs. A run pays approved time entries and approved leave requests that no run has paid yet, dated up to the end
 * of its period, so time approved late or added afterwards is paid as back pay in a later run rather than lost. Like
 * invoices and unbilled time, nothing is paid twice, so runs can overlap: a run can pay some people now and leave
 * others for a run of their own. Time before the first pay period (or the WorkflowMax switch-over date) was paid
 * elsewhere and is never picked up. A finalised run can be reopened, which makes its time and leave unpaid again.
 */
class Payroll
{
    public const LEAVE_LABELS = ['annual' => 'Annual leave', 'personal' => 'Personal/carer’s leave'];

    public function __construct(private PaygWithholding $withholding) {}

    public static function lockOrganisation(): void
    {
        Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
    }

    /** The first date pay runs pay for. */
    public static function paysFrom(): string
    {
        $first = (string) PayrollPeriod::min('start_date');
        $cutover = (string) (Organisation::option('time_cutover') ?? '');

        return substr(max($first, $cutover), 0, 10);
    }

    /**
     * What locking the period would pay, person by person, without saving anything.
     *
     * @param  array<int|string, string|null>  $taxOverrides  user ID → tax to withhold instead of the calculated amount
     * @return array{lines: array<int, array>, waiting: array<int, array{name: string, hours: float, leave: float}>, from: string}
     */
    public function draft(PayrollPeriod $period, ?string $paymentDate = null, array $taxOverrides = []): array
    {
        $from = self::paysFrom();
        $end = substr((string) $period->end_date, 0, 10);
        $start = substr((string) $period->start_date, 0, 10);
        $paymentDate ??= substr((string) ($period->payment_date ?? $period->end_date), 0, 10);

        $unpaid = TimesheetEntry::whereNull('payroll_period_id')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $end)
            ->whereHas('week')->with('week')->get();
        [$entries, $pendingTime] = $unpaid->partition(fn ($entry) => $entry->week->status === 'approved');
        $leave = LeaveRequest::whereNull('payroll_period_id')->whereDate('leave_date', '>=', $from)->whereDate('leave_date', '<=', $end)
            ->whereIn('status', ['submitted', 'approved'])->get();
        [$approvedLeave, $pendingLeave] = $leave->partition(fn ($request) => $request->status === 'approved');

        $entries = $entries->groupBy(fn ($entry) => $entry->week->user_id);
        $approvedLeave = $approvedLeave->groupBy('user_id');
        $ids = $entries->keys()->merge($approvedLeave->keys())->merge($pendingTime->map(fn ($entry) => $entry->week->user_id))->merge($pendingLeave->pluck('user_id'))->unique();
        $people = User::whereKey($ids)->get()->keyBy('id');
        $memberships = OrganisationMembership::where('organisation_id', Organisation::currentId())->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $profiles = LeaveEntitlement::whereIn('user_id', $ids)->where('effective_from', '<=', $end)->orderByDesc('effective_from')->get()->groupBy('user_id');
        $balances = LeaveLedgerEntry::whereIn('user_id', $ids)->selectRaw('user_id, leave_type, SUM(hours) AS balance')->groupBy('user_id', 'leave_type')->get()
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('balance', 'leave_type'));
        $days = (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;

        $lines = [];
        foreach ($entries->keys()->merge($approvedLeave->keys())->unique() as $id) {
            $lines[$id] = $this->line($people[$id], $memberships->get($id), $entries->get($id, collect()), $approvedLeave->get($id, collect()),
                $profiles->get($id, collect()), $balances->get($id, collect()), $start, $days, $paymentDate, $taxOverrides[$id] ?? null);
        }
        uasort($lines, fn ($a, $b) => strcasecmp($a['staff_name'], $b['staff_name']));

        $waiting = [];
        foreach ($pendingTime as $entry) {
            $waiting[$entry->week->user_id]['hours'] = ($waiting[$entry->week->user_id]['hours'] ?? 0) + (float) $entry->hours;
        }
        foreach ($pendingLeave as $request) {
            $waiting[$request->user_id]['leave'] = ($waiting[$request->user_id]['leave'] ?? 0) + (float) $request->hours;
        }
        foreach ($waiting as $id => $hours) {
            $waiting[$id] = ['name' => $people[$id]->name, 'hours' => $hours['hours'] ?? 0, 'leave' => $hours['leave'] ?? 0];
        }

        return ['lines' => $lines, 'waiting' => $waiting, 'from' => $from];
    }

    /**
     * @param  array<int|string, string|null>  $taxOverrides
     * @param  list<int>|null  $only  the people to pay in this run; everyone else's time stays unpaid for a later run
     */
    public function lock(PayrollPeriod $period, User $operator, string $paymentDate, array $taxOverrides = [], ?array $only = null): void
    {
        DB::transaction(function () use ($period, $operator, $paymentDate, $taxOverrides, $only) {
            self::lockOrganisation();
            $period = PayrollPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_if($period->locked_at, 409, 'This period is already locked.');

            $draft = $this->draft($period, $paymentDate, $taxOverrides);
            if ($only !== null) {
                $draft['lines'] = array_filter($draft['lines'], fn ($line) => in_array($line['user_id'], $only, true));
            }
            if (! $draft['lines']) {
                throw ValidationException::withMessages(['period' => 'Choose at least one person to pay.']);
            }
            foreach ($draft['lines'] as $line) {
                if ($line['problem']) {
                    throw ValidationException::withMessages(['period' => $line['problem']]);
                }
                if ($line['tax_amount'] === null) {
                    throw ValidationException::withMessages(['tax.'.$line['user_id'] => 'Enter the tax to withhold for '.$line['staff_name'].'. '.$line['tax_basis'].'.']);
                }
            }

            foreach ($draft['lines'] as $line) {
                $paid = TimesheetEntry::whereIn('id', $line['entry_ids'])->whereNull('payroll_period_id')->update(['payroll_period_id' => $period->id]);
                $paidLeave = LeaveRequest::whereIn('id', $line['leave_ids'])->whereNull('payroll_period_id')->update(['payroll_period_id' => $period->id]);
                abort_if($paid !== count($line['entry_ids']) || $paidLeave !== count($line['leave_ids']), 409, 'Some of this time was paid by another pay run. Refresh and try again.');

                $user = User::findOrFail($line['user_id']);
                foreach (self::LEAVE_LABELS as $type => $label) {
                    $this->postLedger($period, $user, $type, 'accrual', BigDecimal::of($line['accrued'][$type]), 'Pro-rata accrual for qualifying hours');
                    $this->postLedger($period, $user, $type, 'usage', BigDecimal::of($line['used'][$type])->negated(), 'Approved paid leave taken');
                }
                $period->lines()->create(array_intersect_key($line, array_flip((new \App\Models\PayrollLine)->getFillable())));
            }

            $period->update(['locked_at' => now(), 'locked_by' => $operator->id, 'payment_date' => $paymentDate]);
        }, 3);
    }

    /**
     * Undo a finalised run: its payslips and leave postings are removed and its time and leave become unpaid, ready to be
     * paid again. A later run that paid any of the same people has to be reopened first, since its leave balances and
     * year-to-date figures were worked out on top of this one.
     */
    public function reopen(PayrollPeriod $period): void
    {
        DB::transaction(function () use ($period) {
            self::lockOrganisation();
            $period = PayrollPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_unless($period->locked_at, 409, 'This pay run isn’t finalised.');

            $people = $period->lines()->pluck('user_id');
            $later = PayrollPeriod::whereKeyNot($period->id)->whereNotNull('locked_at')->where('locked_at', '>=', $period->locked_at)
                ->whereHas('lines', fn ($query) => $query->whereIn('user_id', $people))->orderBy('locked_at')->get()
                ->filter(fn ($other) => $other->locked_at > $period->locked_at || $other->id > $period->id);
            if ($later->isNotEmpty()) {
                $run = $later->first();
                throw ValidationException::withMessages(['period' => 'The pay run for '.$run->label().' was finalised later and pays some of the same people. Reopen it first.']);
            }

            LeaveLedgerEntry::where('payroll_period_id', $period->id)->delete();
            TimesheetEntry::where('payroll_period_id', $period->id)->update(['payroll_period_id' => null]);
            LeaveRequest::where('payroll_period_id', $period->id)->update(['payroll_period_id' => null]);
            $period->lines()->delete();
            $period->update(['locked_at' => null, 'locked_by' => null]);
        }, 3);
    }

    private function line(User $user, ?OrganisationMembership $membership, Collection $entries, Collection $leave, Collection $profiles, Collection $balances,
        string $start, int $days, string $paymentDate, ?string $taxOverride): array
    {
        $zero = BigDecimal::zero();
        $worked = $ordinary = $paidHours = $gross = $ote = $zero;
        $eligible = $dailyHours = $groups = [];
        $accrued = $used = ['annual' => $zero, 'personal' => $zero];
        $add = function (string $key, string $label, BigDecimal $hours, string $rate, BigDecimal $amount, bool $isOte) use (&$groups) {
            $groups[$key] ??= ['label' => $label, 'hours' => BigDecimal::zero(), 'rate' => $rate, 'amount' => BigDecimal::zero(), 'ote' => $isOte];
            $groups[$key]['hours'] = $groups[$key]['hours']->plus($hours);
            $groups[$key]['amount'] = $groups[$key]['amount']->plus($amount);
        };

        foreach ($entries->sortBy('entry_date') as $entry) {
            $date = $entry->entry_date->toDateString();
            $hours = BigDecimal::of($entry->hours);
            $amount = BigDecimal::of($entry->labourCost());
            $rate = (string) BigDecimal::of($entry->pay_rate)->multipliedBy($entry->multiplier)->toScale(2, RoundingMode::HalfUp);
            $worked = $worked->plus($hours);
            $gross = $gross->plus($amount);
            $dailyHours[$date] = ($dailyHours[$date] ?? $zero)->plus($hours);
            $label = ($entry->is_ordinary ? 'Ordinary hours' : 'Overtime').((float) $entry->multiplier !== 1.0 ? ' ×'.rtrim(rtrim((string) $entry->multiplier, '0'), '.') : '');
            $back = $date < $start;
            $add(($entry->is_ordinary ? 'o' : 'x').'|'.$rate.'|'.(int) $back, $label.($back ? ' (back pay)' : ''), $hours, $rate, $amount, (bool) $entry->is_ordinary);
            if ($entry->is_ordinary) {
                $ordinary = $ordinary->plus($hours);
                $ote = $ote->plus($amount);
                $eligible[$date] = ($eligible[$date] ?? $zero)->plus($hours);
            }
        }

        foreach ($leave->sortBy('leave_date') as $request) {
            $date = substr((string) $request->leave_date, 0, 10);
            $hours = BigDecimal::of($request->hours);
            $dailyHours[$date] = ($dailyHours[$date] ?? $zero)->plus($hours);
            if ($request->leave_type === 'unpaid') {
                continue;
            }
            $amount = $hours->multipliedBy($request->pay_rate ?? '0')->toScale(2, RoundingMode::HalfUp);
            $paidHours = $paidHours->plus($hours);
            $gross = $gross->plus($amount);
            $ote = $ote->plus($amount);
            $back = $date < $start;
            $add('l|'.$request->leave_type.'|'.$request->pay_rate.'|'.(int) $back, (self::LEAVE_LABELS[$request->leave_type] ?? 'Leave').($back ? ' (back pay)' : ''),
                $hours, (string) BigDecimal::of($request->pay_rate ?? '0')->toScale(2), $amount, true);
            $eligible[$date] = ($eligible[$date] ?? $zero)->plus($hours);
            $used[$request->leave_type] = $used[$request->leave_type]->plus($hours);
        }

        foreach ($dailyHours as $date => $hours) {
            if ($hours->isGreaterThan(24)) {
                throw ValidationException::withMessages(['period' => $user->name.' has more than 24 hours of combined work and leave on '.$date.'.']);
            }
        }

        $problem = null;
        foreach ($eligible as $date => $hours) {
            $profile = $profiles->first(fn ($profile) => $profile->effective_from <= $date);
            if (! $profile) {
                $problem = 'Set a leave entitlement effective on or before '.$date.' for '.$user->name.'.';
                break;
            }
            foreach (array_keys($accrued) as $type) {
                $annualHours = BigDecimal::of($profile->{$type.'_leave_days'})->multipliedBy($profile->hours_per_leave_day);
                $accrued[$type] = $accrued[$type]->plus($hours->multipliedBy($annualHours)->dividedBy($profile->ordinary_hours_per_year, 12, RoundingMode::HalfUp));
            }
        }

        $gross = $gross->toScale(2, RoundingMode::HalfUp);
        $tax = $this->withholding->calculate((string) $gross, $days, (bool) ($membership->tax_free_threshold ?? true), (bool) ($membership->tax_resident ?? true),
            (string) ($membership->extra_tax_per_week ?? '0'), $paymentDate);
        $withheld = $taxOverride !== null && $taxOverride !== '' ? (string) BigDecimal::of($taxOverride)->toScale(2, RoundingMode::HalfUp) : $tax['amount'];
        if ($withheld !== null && BigDecimal::of($withheld)->isGreaterThan($gross)) {
            throw ValidationException::withMessages(['tax.'.$user->id => 'Tax for '.$user->name.' can’t be more than their gross pay.']);
        }
        $superRate = (string) BigDecimal::of($membership?->super_rate ?? Organisation::option('super_rate') ?? '12')->toScale(2);
        $super = $ote->multipliedBy($superRate)->dividedBy(100, 2, RoundingMode::HalfUp);

        $leaveSummary = [];
        foreach (self::LEAVE_LABELS as $type => $label) {
            $leaveSummary[$type] = [
                'accrued' => (string) $accrued[$type]->toScale(4, RoundingMode::HalfUp), 'taken' => (string) $used[$type]->toScale(2),
                'balance' => (string) BigDecimal::of((string) ($balances[$type] ?? '0'))->plus($accrued[$type])->minus($used[$type])->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return [
            'user_id' => $user->id, 'staff_name' => $user->name, 'problem' => $problem,
            'entry_ids' => $entries->pluck('id')->all(), 'leave_ids' => $leave->pluck('id')->all(),
            'accrued' => array_map('strval', $accrued), 'used' => array_map('strval', $used),
            'worked_hours' => (string) $worked, 'ordinary_hours' => (string) $ordinary, 'paid_leave_hours' => (string) $paidHours,
            'gross_amount' => (string) $gross, 'ote_amount' => (string) $ote->toScale(2, RoundingMode::HalfUp),
            'earnings' => array_values(array_map(fn ($group) => [
                'label' => $group['label'], 'hours' => (string) $group['hours'], 'rate' => $group['rate'], 'amount' => (string) $group['amount']->toScale(2, RoundingMode::HalfUp), 'ote' => $group['ote'],
            ], $groups)),
            'tax_calculated' => $tax['amount'], 'tax_basis' => $withheld !== $tax['amount'] && $withheld !== null ? 'Entered by the payroll administrator' : $tax['basis'],
            'tax_amount' => $withheld, 'net_amount' => $withheld === null ? null : (string) $gross->minus($withheld),
            'super_rate' => $superRate, 'super_amount' => (string) $super,
            'super_fund' => implode(' · ', array_filter([$membership?->super_fund_name, $membership?->super_fund_usi ? 'USI '.$membership->super_fund_usi : null,
                $membership?->super_member_number ? 'Member '.$membership->super_member_number : null])) ?: null,
            'leave' => $leaveSummary,
        ];
    }

    private function postLedger(PayrollPeriod $period, User $user, string $type, string $kind, BigDecimal $hours, string $reason): void
    {
        $hours = $hours->toScale(6, RoundingMode::HalfUp);
        if (! $hours->isZero()) {
            LeaveLedgerEntry::create([
                'user_id' => $user->id, 'payroll_period_id' => $period->id,
                'leave_type' => $type, 'kind' => $kind, 'hours' => (string) $hours, 'reason' => $reason,
            ]);
        }
    }
}
