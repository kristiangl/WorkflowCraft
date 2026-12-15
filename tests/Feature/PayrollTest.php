<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\PayrollPeriod;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pay_run_pays_approved_time_with_tax_super_leave_and_payslips(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $staff = User::factory()->create(['is_active' => true, 'base_pay_rate' => 50]);
        $other = User::factory()->create(['is_active' => true]);
        $client = Client::create(['name' => 'Example client']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'P-1', 'name' => 'Example job']);
        $task = Task::create(['name' => 'Example task']);
        $assignment = $job->jobTasks()->create(['task_id' => $task->id]);
        $sheet = TimesheetWeek::create(['user_id' => $staff->id, 'week_start' => '2026-07-06', 'status' => 'submitted']);
        $entry = ['job_task_id' => $assignment->id, 'entry_date' => '2026-07-06', 'is_billable' => false,
            'pay_rate' => 50, 'billable_rate' => 0, 'multiply_billable' => false];
        $sheet->entries()->create($entry + ['hours' => 8, 'multiplier' => 1, 'is_ordinary' => true]);
        $sheet->entries()->create($entry + ['hours' => 3, 'multiplier' => 1.5, 'is_ordinary' => false]);

        $this->actingAs($staff)->post(route('leave.request'), ['leave_date' => '2026-07-07', 'leave_type' => 'annual', 'hours' => 4])->assertRedirect();
        $leave = LeaveRequest::sole();
        $this->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('payroll.create'), ['start_date' => '2026-07-06', 'end_date' => '2026-07-12', 'payment_date' => '2026-07-13'])->assertRedirect();
        $period = PayrollPeriod::sole();
        $this->get(route('payroll.show', $period))->assertOk()->assertSee('Waiting for approval')->assertSee('11.00 h on timesheets not yet approved', false);

        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('leave.review', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('payroll.lock', $period), ['payment_date' => '2026-07-13', 'pay' => [$staff->id]])->assertSessionHasErrors('period');
        // Entitlements are full-time days; 12 qualifying hours earn 12 × 26 ÷ 260 = 1.2 hours of a 26-day entitlement.
        $this->post(route('payroll.entitlement', $staff), ['effective_from' => '2026-01-01', 'annual_leave_days' => 26, 'personal_leave_days' => 13])->assertRedirect();
        $this->assertEquals([7.6, 1976], [(float) \App\Models\LeaveEntitlement::sole()->hours_per_leave_day, (float) \App\Models\LeaveEntitlement::sole()->ordinary_hours_per_year]);
        $this->get(route('payroll.index'))->assertOk()->assertSee('26 annual days')->assertSee('full-time day of 7.6 hours');
        $this->put(route('payroll.pay-details', $staff), ['tax_free_threshold' => 1, 'tax_resident' => 1, 'extra_tax_per_week' => 0,
            'super_fund_name' => 'Example Super', 'super_fund_usi' => 'EXA0001AU', 'super_member_number' => '123456'])->assertRedirect();

        // Gross 8 × $50 + 3 × $75 + 4 h leave × $50 = $825. Weekly tax on $825 with the threshold is $87. Super is 12% of the
        // $600 of ordinary time earnings, leaving out overtime.
        $this->get(route('payroll.show', $period))->assertOk()->assertSee('$825.00')->assertSee('value="87.00"', false)->assertSee('$72.00')
            ->assertSee('Overtime ×1.5: 3.00 h × $75.00');
        $this->post(route('payroll.lock', $period), ['payment_date' => '2026-07-13', 'tax' => [$staff->id => '87.00'], 'pay' => [$staff->id]])->assertRedirect();
        $line = $period->fresh()->lines()->sole();
        $this->assertNotNull($period->fresh()->locked_at);
        $this->assertSame(['825.00', '87.00', '738.00', '600.00', '72.00'], [$line->gross_amount, $line->tax_amount, $line->net_amount, $line->ote_amount, $line->super_amount]);
        $this->assertSame('ATO Schedule 1 2026–27, weekly, tax-free threshold claimed', $line->tax_basis);
        $this->assertSame('Example Super · USI EXA0001AU · Member 123456', $line->super_fund);
        $this->assertSame(1.2, (float) LeaveLedgerEntry::where('leave_type', 'annual')->where('kind', 'accrual')->sole()->hours);
        $this->assertSame(0.6, (float) LeaveLedgerEntry::where('leave_type', 'personal')->where('kind', 'accrual')->sole()->hours);
        $this->assertSame(-4.0, (float) LeaveLedgerEntry::where('kind', 'usage')->sole()->hours);
        $this->assertSame('-2.80', $line->leave['annual']['balance']);
        $this->post(route('payroll.lock', $period), ['payment_date' => '2026-07-13', 'pay' => [$staff->id]])->assertConflict();
        $this->assertDatabaseCount('leave_ledger_entries', 3);

        $csv = $this->get(route('payroll.export', [$period, 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('PAYG tax withheld', $csv);
        $this->assertStringContainsString('825.00,87.00,738.00,600.00,12%,72.00,"Example Super · USI EXA0001AU · Member 123456",1.20,4.00,\'-2.80,0.60', $csv);
        $this->get(route('payroll.export', [$period, 'pdf']))->assertOk();

        // Staff see their own payslips, with year-to-date totals; nobody else's.
        $this->actingAs($staff)->get(route('payslips.index'))->assertOk()->assertSee('13 Jul 2026')->assertSee('$738.00');
        $this->get(route('payslips.show', $line))->assertOk()->assertSee('Net pay')->assertSee('−$87.00')->assertSee('Example Super')
            ->assertSee('Overtime ×1.5')->assertSee('Annual leave');
        $this->assertSame('application/pdf', $this->get(route('payslips.pdf', $line))->assertOk()->headers->get('Content-Type'));
        $this->actingAs($other)->get(route('payslips.show', $line))->assertForbidden();
        $this->get(route('leave.index'))->assertOk();
        $this->actingAs($staff)->get(route('leave.index'))->assertOk()->assertSee('-2.80 h');

        // Paid time can't change, but time added late for a paid week is paid as back pay in the next run.
        $paid = $sheet->entries()->where('hours', 8)->sole();
        $this->actingAs($admin)->post(route('timesheets.decide', $sheet), ['decision' => 'reopened', 'review_note' => 'Add the missed hour'])->assertRedirect();
        $this->actingAs($staff)->delete(route('timesheets.delete', $paid))->assertSessionHasErrors('entry_date');
        $this->post(route('timesheets.store'), ['job_task_id' => $assignment->id, 'entry_date' => '2026-07-08', 'hours' => 1])->assertSessionHasNoErrors();
        $this->post(route('timesheets.submit', $sheet))->assertRedirect();
        $this->actingAs($admin)->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('payroll.create'), ['start_date' => '2026-07-13', 'end_date' => '2026-07-19'])->assertRedirect();
        $next = PayrollPeriod::where('start_date', '2026-07-13')->sole();
        $this->get(route('payroll.show', $next))->assertOk()->assertSee('Ordinary hours (back pay): 1.00 h × $50.00');
        $this->post(route('payroll.lock', $next), ['payment_date' => '2026-07-20', 'pay' => [$staff->id]])->assertRedirect();
        $this->assertSame('50.00', $next->lines()->sole()->gross_amount);
        $this->assertSame(['gross' => 875.0, 'tax' => 87.0, 'net' => 788.0, 'super' => 78.0], $next->lines()->sole()->yearToDate());
    }

    public function test_tax_follows_the_ato_weekly_formula_for_each_pay_length(): void
    {
        $tax = new \App\Services\Payroll\PaygWithholding;
        $weekly = fn ($gross, $threshold = true) => $tax->calculate($gross, 7, $threshold, true, '0', '2026-07-10')['amount'];
        // Amounts from the ATO weekly tax table for payments from 1 July 2026.
        foreach (['400' => ['6.00', '72.00'], '500' => ['21.00', '90.00'], '700' => ['65.00', '152.00'], '1000' => ['138.00', '249.00'], '1500' => ['299.00', '409.00'],
            '2000' => ['459.00', '569.00'], '3000' => ['807.00', '942.00'], '4000' => ['1225.00', '1387.00']] as $gross => [$with, $without]) {
            $this->assertSame([$with, $without], [$weekly($gross), $weekly($gross, false)], "Weekly earnings of \${$gross}");
        }
        $this->assertSame('276.00', $tax->calculate('2000', 14, true, true, '0', '2026-07-10')['amount']);
        $this->assertSame('598.00', $tax->calculate('4333.33', 31, true, true, '0', '2026-07-31')['amount']);
        $this->assertSame('158.00', $tax->calculate('1000', 7, true, true, '20', '2026-07-10')['amount']);
        $this->assertNull($tax->calculate('1000', 7, true, false, '0', '2026-07-10')['amount']);
        $this->assertNull($tax->calculate('1000', 7, true, true, '0', '2026-06-30')['amount']);
    }

    public function test_runs_can_overlap_pay_chosen_people_and_be_reopened(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin', 'base_pay_rate' => 60]);
        $garry = User::factory()->create(['is_active' => true, 'base_pay_rate' => 40]);
        $client = Client::create(['name' => 'Example client']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'P-1', 'name' => 'Example job']);
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Example task'])->id]);
        foreach ([$admin, $garry] as $person) {
            $sheet = TimesheetWeek::create(['user_id' => $person->id, 'week_start' => '2026-07-06', 'status' => 'approved']);
            $sheet->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-07-06', 'is_billable' => false, 'hours' => 8, 'multiplier' => 1,
                'is_ordinary' => true, 'pay_rate' => $person->base_pay_rate, 'billable_rate' => 0, 'multiply_billable' => false]);
        }
        $this->actingAs($admin);
        foreach ([$admin, $garry] as $person) {
            $this->post(route('payroll.entitlement', $person), ['effective_from' => '2026-01-01', 'annual_leave_days' => 20, 'personal_leave_days' => 10])->assertRedirect();
        }

        // Pay only the admin first; nobody ticked is refused.
        $this->post(route('payroll.create'), ['start_date' => '2026-07-06', 'end_date' => '2026-07-12'])->assertRedirect();
        $first = PayrollPeriod::sole();
        $this->get(route('payroll.show', $first))->assertOk()->assertSee('name="pay[]"', false);
        $this->post(route('payroll.lock', $first), ['payment_date' => '2026-07-13'])->assertSessionHasErrors('pay');
        $this->post(route('payroll.lock', $first), ['payment_date' => '2026-07-13', 'pay' => [$admin->id]])->assertRedirect();
        $this->assertSame([$admin->id], $first->lines()->pluck('user_id')->all());

        // A second run for the same dates pays Garry, and only Garry: the admin's time is already paid.
        $this->post(route('payroll.create'), ['start_date' => '2026-07-06', 'end_date' => '2026-07-12'])->assertSessionHasNoErrors();
        $second = PayrollPeriod::latest('id')->first();
        $this->post(route('payroll.lock', $second), ['payment_date' => '2026-07-14', 'pay' => [$admin->id, $garry->id]])->assertRedirect();
        $this->assertSame([$garry->id], $second->lines()->pluck('user_id')->all());
        $this->assertSame('320.00', $second->lines()->sole()->gross_amount);

        // Reopening the admin's run undoes it without touching Garry's, and it can be finalised again.
        $this->post(route('payroll.reopen', $first))->assertRedirect();
        $this->assertNull($first->fresh()->locked_at);
        $this->assertSame(0, $first->lines()->count());
        $this->assertSame(0, LeaveLedgerEntry::where('payroll_period_id', $first->id)->count());
        $this->assertSame(1, \App\Models\TimesheetEntry::whereNull('payroll_period_id')->count());
        $this->assertNotNull($second->fresh()->locked_at);
        $this->post(route('payroll.lock', $first), ['payment_date' => '2026-07-13', 'pay' => [$admin->id]])->assertRedirect();
        $this->assertSame('480.00', $first->lines()->sole()->gross_amount);

        // A run can't be reopened while a later run paid the same person, and only an open run can be deleted.
        $this->post(route('payroll.create'), ['start_date' => '2026-07-13', 'end_date' => '2026-07-19'])->assertRedirect();
        $third = PayrollPeriod::latest('id')->first();
        $this->delete(route('payroll.destroy', $first))->assertConflict();
        $this->delete(route('payroll.destroy', $third))->assertRedirect(route('payroll.index'));
        $this->assertNull(PayrollPeriod::find($third->id));
        $this->post(route('payroll.reopen', $second))->assertRedirect();
        $garrySheet = TimesheetWeek::where('user_id', $garry->id)->sole();
        $garrySheet->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-07-07', 'is_billable' => false, 'hours' => 2, 'multiplier' => 1,
            'is_ordinary' => true, 'pay_rate' => 40, 'billable_rate' => 0, 'multiply_billable' => false]);
        $this->post(route('payroll.lock', $second), ['payment_date' => '2026-07-14', 'pay' => [$garry->id]])->assertRedirect();
        $this->post(route('payroll.create'), ['start_date' => '2026-07-13', 'end_date' => '2026-07-19'])->assertRedirect();
        $later = PayrollPeriod::latest('id')->first();
        $this->assertSame('400.00', $second->lines()->sole()->gross_amount);
        TimesheetWeek::create(['user_id' => $garry->id, 'week_start' => '2026-07-13', 'status' => 'approved'])->entries()->create(['job_task_id' => $assignment->id,
            'entry_date' => '2026-07-14', 'is_billable' => false, 'hours' => 1, 'multiplier' => 1, 'is_ordinary' => true, 'pay_rate' => 40, 'billable_rate' => 0, 'multiply_billable' => false]);
        $this->post(route('payroll.lock', $later), ['payment_date' => '2026-07-20', 'pay' => [$garry->id]])->assertRedirect();
        $this->post(route('payroll.reopen', $second))->assertSessionHasErrors('period');
        $this->assertNotNull($second->fresh()->locked_at);
    }
}
