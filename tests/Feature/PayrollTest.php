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

    public function test_payroll_posts_pro_rata_accrual_and_usage_once_and_locks_time(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $staff = User::factory()->create(['is_active' => true, 'base_pay_rate' => 50]);
        $client = Client::create(['name' => 'Example client']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'P-1', 'name' => 'Example job']);
        $task = Task::create(['name' => 'Example task']);
        $assignment = $job->jobTasks()->create(['task_id' => $task->id]);
        $sheet = TimesheetWeek::create(['user_id' => $staff->id, 'week_start' => '2026-01-05', 'status' => 'submitted']);
        $entry = ['job_task_id' => $assignment->id, 'entry_date' => '2026-01-05', 'is_billable' => false,
            'pay_rate' => 50, 'billable_rate' => 0, 'multiply_billable' => false];
        $sheet->entries()->create($entry + ['hours' => 8, 'multiplier' => 1, 'is_ordinary' => true]);
        $sheet->entries()->create($entry + ['hours' => 3, 'multiplier' => 1.5, 'is_ordinary' => false]);

        $this->actingAs($staff)->post(route('leave.request'), ['leave_date' => '2026-01-06', 'leave_type' => 'annual', 'hours' => 4])->assertRedirect();
        $leave = LeaveRequest::sole();
        $this->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('payroll.create'), ['start_date' => '2026-01-05', 'end_date' => '2026-01-11'])->assertRedirect();
        $period = PayrollPeriod::sole();
        $this->post(route('payroll.lock', $period))->assertSessionHasErrors('period');

        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('leave.review', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('payroll.lock', $period))->assertSessionHasErrors('period');
        // Entitlements are full-time days; 12 qualifying hours earn 12 × 26 ÷ 260 = 1.2 hours of a 26-day entitlement.
        $this->post(route('payroll.entitlement', $staff), ['effective_from' => '2026-01-01', 'annual_leave_days' => 26, 'personal_leave_days' => 13])->assertRedirect();
        $this->assertEquals([7.6, 1976], [(float) \App\Models\LeaveEntitlement::sole()->hours_per_leave_day, (float) \App\Models\LeaveEntitlement::sole()->ordinary_hours_per_year]);
        $this->get(route('payroll.index'))->assertOk()->assertSee('26 annual days')->assertSee('full-time day of 7.6 hours');
        $this->post(route('payroll.lock', $period))->assertRedirect();
        $this->assertNotNull($period->fresh()->locked_at);
        $this->assertSame(825.0, (float) $period->lines()->sole()->gross_amount);
        $this->assertSame(1.2, (float) LeaveLedgerEntry::where('leave_type', 'annual')->where('kind', 'accrual')->sole()->hours);
        $this->assertSame(0.6, (float) LeaveLedgerEntry::where('leave_type', 'personal')->where('kind', 'accrual')->sole()->hours);
        $this->assertSame(-4.0, (float) LeaveLedgerEntry::where('kind', 'usage')->sole()->hours);
        $this->post(route('payroll.lock', $period))->assertConflict();
        $this->assertDatabaseCount('leave_ledger_entries', 3);
        $this->get(route('payroll.show', $period))->assertOk()->assertSee('825.00');

        $this->actingAs($staff)->get(route('leave.index'))->assertOk()->assertSee('-2.80 h');
        $this->post(route('leave.request'), ['leave_date' => '2026-01-11', 'leave_type' => 'unpaid', 'hours' => 4])->assertSessionHasErrors('leave_date');
        $this->post(route('timesheets.store'), ['job_task_id' => $assignment->id, 'entry_date' => '2026-01-11',
            'hours' => 1, 'multiplier' => 1, 'multiply_billable' => false])->assertSessionHasErrors('entry_date');
    }
}
