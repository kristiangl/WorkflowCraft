<?php

namespace App\Http\Controllers;

use App\Models\LeaveEntitlement;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\PayrollLine;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll;
use App\Services\TableExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

        // Suggest the period after the latest one, the same length as timesheets.
        $latest = PayrollPeriod::orderByDesc('end_date')->first();
        $next = null;
        if ($latest) {
            $start = \Carbon\CarbonImmutable::parse(substr((string) $latest->end_date, 0, 10))->addDay();
            $next = ['start' => $start->toDateString(), 'end' => $start->addDays(\App\Services\Timesheets\TimesheetPeriod::fortnightly() ? 13 : 6)->toDateString()];
        }

        return view('payroll.index', compact('periods', 'memberships', 'profiles', 'next'));
    }

    public function create(Request $request)
    {
        $this->admin($request);
        $dates = $request->validate([
            'start_date' => 'required|date_format:Y-m-d',
            // A period can end up to a month ahead, for paying early. Time after the run is paid as back pay next run.
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:'.now(Organisation::timezone())->addMonth()->toDateString(),
            'payment_date' => 'nullable|date_format:Y-m-d',
        ]);
        $dates['payment_date'] ??= $dates['end_date'];

        // Periods may overlap: a run only ever pays time no other run has paid, so someone paid early or late gets a run
        // of their own for the same dates without anyone being paid twice.
        $period = PayrollPeriod::create($dates);

        return redirect()->route('payroll.show', $period)->with('notice', 'Payroll period created.');
    }

    public function show(Request $request, PayrollPeriod $period, Payroll $payroll)
    {
        $this->admin($request);
        $period->load(['lines' => fn ($query) => $query->orderBy('staff_name')]);

        return view('payroll.show', ['period' => $period, 'draft' => $period->locked_at ? null : $payroll->draft($period)]);
    }

    public function export(Request $request, PayrollPeriod $period, string $format, TableExport $export)
    {
        $this->admin($request);
        abort_unless($period->locked_at, 409, 'Lock payroll before exporting.');
        $hours = fn ($value) => number_format((float) $value, 2, '.', '');
        $money = fn ($value) => $value === null ? '' : number_format((float) $value, 2, '.', '');
        $lines = $period->lines()->orderBy('staff_name')->get();
        $rows = $lines->map(fn ($line) => [
            $line->staff_name, $hours($line->ordinary_hours), $hours((float) $line->worked_hours - (float) $line->ordinary_hours), $hours($line->paid_leave_hours),
            $money($line->gross_amount), $money($line->tax_amount), $money($line->net_amount ?? $line->gross_amount), $money($line->ote_amount),
            $line->super_rate !== null ? rtrim(rtrim((string) $line->super_rate, '0'), '.').'%' : '', $money($line->super_amount), $line->super_fund ?? '',
            $hours($line->leave['annual']['accrued'] ?? 0), $hours($line->leave['annual']['taken'] ?? 0), $hours($line->leave['annual']['balance'] ?? 0),
            $hours($line->leave['personal']['accrued'] ?? 0), $hours($line->leave['personal']['taken'] ?? 0), $hours($line->leave['personal']['balance'] ?? 0),
        ])->all();
        if ($lines->count() > 1) {
            $rows[] = ['Total', $hours($lines->sum('ordinary_hours')), $hours($lines->sum('worked_hours') - $lines->sum('ordinary_hours')), $hours($lines->sum('paid_leave_hours')),
                $money($lines->sum('gross_amount')), $money($lines->sum('tax_amount')), $money($lines->sum(fn ($line) => $line->net_amount ?? $line->gross_amount)),
                $money($lines->sum('ote_amount')), '', $money($lines->sum('super_amount')), '', '', '', '', '', '', ''];
        }
        $organisation = Organisation::current();

        return $export->download($format, 'payroll-'.substr((string) $period->start_date, 0, 10), 'Payroll summary',
            ['Staff', 'Ordinary hours', 'Overtime hours', 'Paid leave hours', 'Gross pay', 'PAYG tax withheld', 'Net pay', 'Ordinary time earnings', 'Super rate', 'Super',
                'Super fund', 'Annual leave accrued (h)', 'Annual leave taken (h)', 'Annual leave balance (h)', 'Personal leave accrued (h)', 'Personal leave taken (h)', 'Personal leave balance (h)'],
            $rows, array_filter([
                'Pay period '.$this->date($period->start_date).' – '.$this->date($period->end_date).', paid '.$period->paidOn()->format('j M Y'),
                trim(($organisation->name ?? 'WorkflowCraft').($organisation->abn ? ' · ABN '.$organisation->abn : '')),
                'Amounts in AUD. Gross pay is total earnings before tax; super is paid on ordinary time earnings.',
            ]), 'payroll');
    }

    public function lock(Request $request, PayrollPeriod $period, Payroll $payroll)
    {
        $this->admin($request);
        $data = $request->validate([
            'payment_date' => 'required|date_format:Y-m-d',
            'tax' => 'nullable|array',
            'tax.*' => 'nullable|numeric|decimal:0,2|min:0|max:9999999',
            'pay' => 'required|array|min:1',
            'pay.*' => 'integer',
        ], ['tax.*.numeric' => 'Enter tax as an amount in dollars.', 'pay.required' => 'Choose at least one person to pay.']);
        $payroll->lock($period, $request->user(), $data['payment_date'], $data['tax'] ?? [], array_map('intval', $data['pay']));

        return redirect()->route('payroll.show', $period)->with('notice', 'Pay run finalised. Payslips are ready and leave has been posted.');
    }

    /** Undo a finalised run so it can be corrected and finalised again. */
    public function reopen(Request $request, PayrollPeriod $period, Payroll $payroll)
    {
        $this->admin($request);
        $payroll->reopen($period);

        return redirect()->route('payroll.show', $period)->with('notice', 'Pay run reopened. Its payslips and leave postings were removed and its time is unpaid again.');
    }

    /** Delete a pay run that isn't finalised. Reopen a finalised one first. */
    public function destroy(Request $request, PayrollPeriod $period)
    {
        $this->admin($request);
        $deleted = PayrollPeriod::whereKey($period->id)->whereNull('locked_at')->delete();
        abort_unless($deleted, 409, 'Reopen this pay run before deleting it.');

        return redirect()->route('payroll.index')->with('notice', 'Pay run deleted.');
    }

    /** Tax and super details used to work out each person's pay. */
    public function payDetails(Request $request, User $user)
    {
        $this->admin($request);
        $membership = Organisation::current()->memberships()->where('user_id', $user->id)->firstOrFail();
        $data = $request->validate([
            'tax_free_threshold' => 'required|boolean',
            'tax_resident' => 'required|boolean',
            'extra_tax_per_week' => 'required|numeric|decimal:0,2|between:0,99999',
            'super_rate' => 'nullable|numeric|decimal:0,2|between:0,100',
            'super_fund_name' => 'nullable|string|max:255',
            'super_fund_usi' => 'nullable|string|max:30',
            'super_member_number' => 'nullable|string|max:50',
        ]);
        $membership->forceFill($data)->save();

        return redirect()->route('payroll.index')->with('notice', 'Pay details saved for '.$user->name.'.');
    }

    /** Staff see their own payslips; administrators can open anyone's. */
    public function payslips(Request $request)
    {
        $lines = PayrollLine::where('user_id', $request->user()->id)->whereHas('period', fn ($query) => $query->whereNotNull('locked_at'))
            ->with('period')->get()->sortByDesc(fn ($line) => $line->period->paidOn()->toDateString())->values();

        return view('payroll.payslips', compact('lines'));
    }

    public function payslip(Request $request, PayrollLine $line)
    {
        return view('payroll.payslip', $this->payslipData($request, $line));
    }

    public function payslipPdf(Request $request, PayrollLine $line)
    {
        $data = $this->payslipData($request, $line);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('payroll.payslip-pdf', $data)->setOption(['isRemoteEnabled' => false])
            ->download('payslip-'.Str::slug($line->staff_name).'-'.$line->period->paidOn()->toDateString().'.pdf')->header('Cache-Control', 'no-store, private');
    }

    private function payslipData(Request $request, PayrollLine $line): array
    {
        $line->load('period');
        // Payroll lines carry no organisation of their own, so the period's organisation scope decides who can see them.
        abort_unless($line->period && PayrollPeriod::whereKey($line->payroll_period_id)->whereNotNull('locked_at')->exists(), 404);
        abort_unless($line->user_id === $request->user()->id || $request->user()->organisationRole() === 'admin', 403);
        $organisation = Organisation::current();

        return ['line' => $line, 'period' => $line->period, 'organisation' => $organisation, 'ytd' => $line->yearToDate(),
            'base' => $organisation->memberships()->where('user_id', $line->user_id)->value('base_pay_rate'),
            'admin' => $request->user()->organisationRole() === 'admin'];
    }

    private function date(mixed $date): string
    {
        return \Carbon\CarbonImmutable::parse(substr((string) $date, 0, 10))->format('j M Y');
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
