<?php

namespace App\Services;

use App\Models\LeaveEntitlement;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\PayrollPeriod;
use App\Models\TimesheetEntry;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Payroll
{
    public static function lockOrganisation(): void
    {
        Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
    }

    public function lock(PayrollPeriod $period, User $operator): void
    {
        DB::transaction(function () use ($period, $operator) {
            self::lockOrganisation();
            $period = PayrollPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_if($period->locked_at, 409, 'This period is already locked.');

            $dates = [$period->start_date, $period->end_date];
            $entries = TimesheetEntry::whereBetween('entry_date', $dates)->whereHas('week')->with('week')->get();
            $leave = LeaveRequest::whereBetween('leave_date', $dates)->whereIn('status', ['submitted', 'approved'])->get();
            if ($entries->contains(fn ($entry) => $entry->week->status !== 'approved') || $leave->contains('status', 'submitted')) {
                throw ValidationException::withMessages(['period' => 'Resolve all pending time and leave before locking this period.']);
            }

            $entries = $entries->groupBy(fn ($entry) => $entry->week->user_id);
            $leave = $leave->groupBy('user_id');
            $ids = $entries->keys()->merge($leave->keys())->unique();
            $people = User::whereKey($ids)->get()->keyBy('id');
            $profiles = LeaveEntitlement::whereIn('user_id', $ids)->where('effective_from', '<=', $period->end_date)
                ->orderByDesc('effective_from')->get()->groupBy('user_id');

            foreach ($ids as $id) {
                $this->postStaff($period, $people[$id], $entries->get($id, collect()), $leave->get($id, collect()), $profiles->get($id, collect()));
            }

            $period->update(['locked_at' => now(), 'locked_by' => $operator->id]);
        }, 3);
    }

    private function postStaff(PayrollPeriod $period, User $user, Collection $entries, Collection $leave, Collection $profiles): void
    {
        $zero = BigDecimal::zero();
        $worked = $ordinary = $paid = $gross = $zero;
        $eligible = $dailyHours = [];
        $accrued = $used = ['annual' => $zero, 'personal' => $zero];

        foreach ($entries as $entry) {
            $date = $entry->entry_date->toDateString();
            $worked = $worked->plus($entry->hours);
            $gross = $gross->plus($entry->labourCost());
            $dailyHours[$date] = ($dailyHours[$date] ?? $zero)->plus($entry->hours);
            if ($entry->is_ordinary) {
                $ordinary = $ordinary->plus($entry->hours);
                $eligible[$date] = ($eligible[$date] ?? $zero)->plus($entry->hours);
            }
        }

        foreach ($leave as $request) {
            $date = $request->leave_date;
            $dailyHours[$date] = ($dailyHours[$date] ?? $zero)->plus($request->hours);
            if ($request->leave_type === 'unpaid') {
                continue;
            }

            $paid = $paid->plus($request->hours);
            $gross = $gross->plus(BigDecimal::of($request->hours)->multipliedBy($request->pay_rate)->toScale(2, RoundingMode::HalfUp));
            $eligible[$date] = ($eligible[$date] ?? $zero)->plus($request->hours);
            $used[$request->leave_type] = $used[$request->leave_type]->plus($request->hours);
        }

        foreach ($dailyHours as $hours) {
            if ($hours->isGreaterThan(24)) {
                throw ValidationException::withMessages(['period' => 'A staff member has more than 24 hours of combined work and leave on a day.']);
            }
        }

        foreach ($eligible as $date => $hours) {
            $profile = $profiles->first(fn ($profile) => $profile->effective_from <= $date);
            if (! $profile) {
                throw ValidationException::withMessages(['period' => 'Set a leave entitlement effective on or before '.$date.' for '.$user->name.'.']);
            }
            foreach (array_keys($accrued) as $type) {
                $annualHours = BigDecimal::of($profile->{$type.'_leave_days'})->multipliedBy($profile->hours_per_leave_day);
                $accrued[$type] = $accrued[$type]->plus($hours->multipliedBy($annualHours)
                    ->dividedBy($profile->ordinary_hours_per_year, 12, RoundingMode::HalfUp));
            }
        }

        foreach ($accrued as $type => $hours) {
            $this->postLedger($period, $user, $type, 'accrual', $hours, 'Pro-rata accrual for qualifying hours');
            $this->postLedger($period, $user, $type, 'usage', $used[$type]->negated(), 'Approved paid leave taken');
        }

        $period->lines()->create([
            'user_id' => $user->id, 'staff_name' => $user->name, 'worked_hours' => (string) $worked,
            'ordinary_hours' => (string) $ordinary, 'paid_leave_hours' => (string) $paid, 'gross_amount' => (string) $gross,
        ]);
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
