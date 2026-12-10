<?php

namespace App\Http\Controllers;

use App\Models\LeaveEntitlement;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll;
use App\Services\TableExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollController extends Controller
{
    public function index(Request $request)
    {
        $this->admin($request);
        $periods = PayrollPeriod::orderByDesc('start_date')->paginate(20);
        $memberships = Organisation::current()->memberships()->accepted()->with('user')->get()->sortBy('user.name');
        $profiles = LeaveEntitlement::orderByDesc('effective_from')->get()->groupBy('user_id');

        return view('payroll.index', compact('periods', 'memberships', 'profiles'));
    }

    public function create(Request $request)
    {
        $this->admin($request);
        $dates = $request->validate([
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:'.now(Organisation::timezone())->toDateString(),
        ]);

        $period = DB::transaction(function () use ($dates) {
            Payroll::lockOrganisation();
            if (PayrollPeriod::where('start_date', '<=', $dates['end_date'])->where('end_date', '>=', $dates['start_date'])->exists()) {
                throw ValidationException::withMessages(['start_date' => 'Payroll periods cannot overlap.']);
            }

            return PayrollPeriod::create($dates);
        }, 3);

        return redirect()->route('payroll.show', $period)->with('notice', 'Payroll period created.');
    }

    public function show(Request $request, PayrollPeriod $period)
    {
        $this->admin($request);

        return view('payroll.show', ['period' => $period->load('lines')]);
    }

    public function export(Request $request, PayrollPeriod $period, string $format, TableExport $export)
    {
        $this->admin($request);
        abort_unless($period->locked_at, 409, 'Lock payroll before exporting.');
        $rows = $period->lines()->orderBy('staff_name')->get()->map(fn ($line) => [
            $line->staff_name, $line->worked_hours, $line->ordinary_hours, $line->paid_leave_hours, $line->gross_amount,
        ])->all();

        return $export->download($format, 'payroll-'.$period->start_date, 'Payroll summary',
            ['Staff', 'Worked hours', 'Ordinary hours', 'Paid leave', 'Gross (AUD)'], $rows,
            [$period->start_date.' – '.$period->end_date, Organisation::current()->name ?? 'WorkflowCraft'], 'payroll');
    }

    public function lock(Request $request, PayrollPeriod $period, Payroll $payroll)
    {
        $this->admin($request);
        $payroll->lock($period, $request->user());

        return redirect()->route('payroll.show', $period)->with('notice', 'Payroll locked and leave posted.');
    }

    public function entitlement(Request $request, User $user)
    {
        $this->admin($request);
        abort_unless(User::everInCurrentOrganisation()->whereKey($user->id)->exists(), 404);
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', Rule::unique('leave_entitlements')
                ->where('organisation_id', Organisation::currentId())->where('user_id', $user->id)],
            'annual_leave_days' => 'required|numeric|decimal:0,2|between:0,366',
            'personal_leave_days' => 'required|numeric|decimal:0,2|between:0,366',
        ]);
        // Entitlements are full-time days. Measured against a full-time year (five days a week, 52 weeks), each hour
        // someone works earns its share, so part-timers accrue in proportion to their hours without their own figures.
        $day = (float) Organisation::option('full_time_hours_per_day') ?: 7.6;
        LeaveEntitlement::create($data + [
            'user_id' => $user->id, 'hours_per_leave_day' => round($day, 2), 'ordinary_hours_per_year' => round($day * 260, 2),
        ]);

        return redirect()->route('payroll.index')->with('notice', 'Entitlement saved for the effective date.');
    }

    public function adjust(Request $request, User $user)
    {
        $this->admin($request);
        abort_unless(User::everInCurrentOrganisation()->whereKey($user->id)->exists(), 404);
        $data = $request->validate([
            'leave_type' => 'required|in:annual,personal',
            'hours' => 'required|numeric|decimal:0,2|between:-10000,10000|not_in:0',
            'reason' => 'required|string|max:255',
        ]);
        LeaveLedgerEntry::create($data + ['user_id' => $user->id, 'kind' => 'adjustment']);

        return redirect()->route('payroll.index')->with('notice', 'Leave balance adjustment posted.');
    }

    public function leave(Request $request)
    {
        $admin = $request->user()->organisationRole() === 'admin';
        $entries = LeaveRequest::with('user')->unless($admin, fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('leave_date')->paginate(20);
        $ledger = LeaveLedgerEntry::where('user_id', $request->user()->id);
        $balances = (clone $ledger)->selectRaw('leave_type, SUM(hours) AS balance')->groupBy('leave_type')->pluck('balance', 'leave_type');
        $ledger = $ledger->latest('id')->limit(20)->get();

        return view('payroll.leave', compact('admin', 'entries', 'balances', 'ledger'));
    }

    public function requestLeave(Request $request)
    {
        $data = $request->validate([
            'leave_date' => 'required|date_format:Y-m-d',
            'leave_type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'hours' => 'required|numeric|decimal:0,2|between:0.01,24',
        ]);
        self::submitLeave($request->user(), ['entry_date' => $data['leave_date'], 'field' => 'leave_date'] + $data);

        return redirect()->route('leave.index')->with('notice', 'Leave request submitted.');
    }

    /** @param array{entry_date: string, leave_type: string, hours: string} $data */
    public static function submitLeave(\App\Models\User $user, array $data): LeaveRequest
    {
        abort_unless($user->is_active, 403);

        return DB::transaction(function () use ($user, $data) {
            Payroll::lockOrganisation();
            PayrollPeriod::checkDate($data['entry_date'], $data['field'] ?? 'entry_date');

            return LeaveRequest::create(['user_id' => $user->id, 'leave_date' => $data['entry_date'], 'leave_type' => $data['leave_type'], 'hours' => $data['hours']]);
        }, 3);
    }

    /** People can withdraw their own leave request until it has been reviewed. */
    public function cancelLeave(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->user_id === $request->user()->id, 403);
        $deleted = LeaveRequest::whereKey($leave->id)->where('status', 'submitted')->delete();
        abort_unless($deleted, 409, 'This leave request has already been reviewed.');

        return back()->with('notice', 'Leave request cancelled.');
    }

    public function reviewLeave(Request $request, LeaveRequest $leave)
    {
        $this->admin($request);
        abort_if($leave->user_id === $request->user()->id && ! $request->user()->maySelfReview(['admin']), 403,
            'Another administrator needs to review your own leave.');
        $data = $request->validate(['decision' => 'required|in:approved,declined']);
        DB::transaction(function () use ($leave, $data, $request) {
            Payroll::lockOrganisation();
            PayrollPeriod::checkDate($leave->leave_date, 'leave_date');
            $membership = Organisation::current()->memberships()->accepted()->where('user_id', $leave->user_id)->firstOrFail();
            $changed = LeaveRequest::whereKey($leave->id)->where('status', 'submitted')->update([
                'status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                'pay_rate' => $data['decision'] === 'approved' && $leave->leave_type !== 'unpaid' ? $membership->base_pay_rate : null,
            ]);
            abort_unless($changed, 409, 'This leave request has already been reviewed.');
        }, 3);

        return redirect()->route('leave.index')->with('notice', 'Leave request '.$data['decision'].'.');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
    }
}
