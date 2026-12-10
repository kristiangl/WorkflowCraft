<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\LeaveRequest;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReviewSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewers_cannot_approve_their_own_work_while_another_reviewer_exists(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin = User::factory()->create(['role' => 'admin']);
        [$job, $sheet] = $this->submittedWeek($manager);
        $expense = JobExpense::create(['work_job_id' => $job->id, 'user_id' => $manager->id, 'expense_date' => '2026-01-05',
            'description' => 'Fuel', 'cost_amount' => 10, 'billable_amount' => 0, 'is_billable' => false]);
        $leave = LeaveRequest::create(['user_id' => $admin->id, 'leave_date' => '2026-01-06', 'leave_type' => 'annual', 'hours' => 7.6]);

        $this->actingAs($manager)->get(route('timesheets.review', $sheet))->assertOk()->assertSee('Another manager or administrator');
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertForbidden();
        $this->post(route('jobs.expenses.review', [$job, $expense]), ['decision' => 'approved'])->assertForbidden();
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('leave.review', $leave), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($otherAdmin)->post(route('leave.review', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($admin);

        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('jobs.expenses.review', [$job, $expense]), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $sheet->fresh()->status);
        $this->assertSame('approved', $expense->fresh()->status);
    }

    public function test_the_organisation_can_let_reviewers_approve_their_own_work(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin = User::factory()->create(['role' => 'admin']);
        [$job, $sheet] = $this->submittedWeek($admin);
        $expense = JobExpense::create(['work_job_id' => $job->id, 'user_id' => $admin->id, 'expense_date' => '2026-01-05',
            'description' => 'Fuel', 'cost_amount' => 10, 'billable_amount' => 0, 'is_billable' => false]);
        $leave = LeaveRequest::create(['user_id' => $admin->id, 'leave_date' => '2026-01-06', 'leave_type' => 'annual', 'hours' => 7.6]);
        $this->actingAs($admin)->get(route('timesheets.index', ['week' => '2026-01-05']))->assertDontSee('Review and approve');

        Organisation::whereKey(1)->update(['settings' => ['self_review' => true]]);
        $this->get(route('timesheets.index', ['week' => '2026-01-05']))->assertSee('Review and approve');
        $this->get(route('timesheets.review', $sheet))->assertOk()->assertSee('Approve week')->assertDontSee('Another manager or administrator');
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('jobs.expenses.review', [$job, $expense]), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('leave.review', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame(['approved', 'approved', 'approved'], [$sheet->fresh()->status, $expense->fresh()->status, $leave->fresh()->status]);
    }

    public function test_a_sole_reviewer_can_still_approve_their_own_week(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'staff']);
        [, $sheet] = $this->submittedWeek($admin);

        $this->actingAs($admin)->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $sheet->fresh()->status);
    }

    public function test_invoiced_weeks_stay_closed_and_issued_invoices_can_be_voided(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $staff = User::factory()->create();
        [$job, $sheet] = $this->submittedWeek($staff);
        $dates = ['invoice_date' => '2026-02-01', 'due_date' => '2026-02-15', 'gst_rate' => 10];
        $this->actingAs($manager)->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('jobs.invoice.store', $job), $dates + ['request_key' => (string) Str::uuid(), 'cutoff_date' => '2026-01-31'])->assertRedirect();
        $invoice = Invoice::sole();
        $entry = $sheet->entries()->sole();
        $this->assertSame($invoice->id, $entry->fresh()->invoice_id);

        $this->post(route('timesheets.decide', $sheet), ['decision' => 'reopened', 'review_note' => 'Fix the task.'])
            ->assertSessionHasErrors('decision');
        $this->post(route('invoices.transition', $invoice), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('invoices.transition', $invoice), ['decision' => 'paid'])->assertRedirect();
        $this->post(route('invoices.transition', $invoice), ['decision' => 'void'])->assertConflict();
        // Marking paid recorded a payment for the balance; removing it reopens the invoice.
        $payment = $invoice->payments()->sole();
        $this->assertSame(22000, $payment->amount_cents);
        $this->delete(route('invoices.payments.delete', [$invoice, $payment]))->assertRedirect();
        $this->assertSame('approved', $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->post(route('invoices.transition', $invoice), ['decision' => 'void'])->assertRedirect();
        $this->assertSame('void', $invoice->fresh()->status);
        $this->assertNull($entry->fresh()->invoice_id);

        $this->post(route('timesheets.decide', $sheet), ['decision' => 'reopened', 'review_note' => 'Fix the task.'])->assertRedirect();
        $this->assertSame('returned', $sheet->fresh()->status);
    }

    public function test_invoice_numbers_are_sequential_per_organisation_and_exports_are_tax_invoices(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $job = $this->job();
        $fields = fn () => ['invoice_date' => '2026-02-01', 'due_date' => '2026-02-15', 'gst_rate' => 10,
            'request_key' => (string) Str::uuid(), 'milestone' => 'Stage 1', 'amount' => '1000.00'];
        $job->update(['billing_type' => 'fixed_fee']);
        $this->actingAs($admin)->put(route('organisations.details'), ['abn' => '51 824 753 557', 'timezone' => 'Australia/Perth'])
            ->assertSessionHasErrors('abn');
        $this->put(route('organisations.details'), ['abn' => '51 824 753 556', 'address' => '1 Hay St, Perth WA 6000', 'timezone' => 'Australia/Sydney'])
            ->assertRedirect();
        $this->assertSame('51824753556', Organisation::installation()->abn);
        $this->assertSame('Australia/Sydney', Organisation::installation()->timezone);
        $this->post(route('jobs.invoice.store', $job), $fields())->assertRedirect();

        $this->post(route('organisations.create'), ['name' => 'Second workspace'])->assertRedirect();
        $this->get(route('dashboard'))->assertOk(); // Arrange the next records in the newly selected organisation.
        $secondJob = $this->job('S-1');
        $secondJob->update(['billing_type' => 'fixed_fee']);
        $this->post(route('jobs.invoice.store', $secondJob), $fields())->assertRedirect();
        $this->post(route('jobs.invoice.store', $secondJob), $fields())->assertRedirect();
        $this->assertSame([1, 2], Invoice::orderBy('id')->pluck('number')->all());

        $this->assertSame([2, 3], Invoice::orderBy('id')->pluck('id')->all());
        $this->post(route('organisations.switch', Organisation::DEFAULT_ID))->assertRedirect();
        $this->get(route('dashboard'))->assertOk();
        $first = Invoice::sole();
        $this->assertSame('INV-000001', $first->number());
        $this->assertSame('Tax invoice', $first->title());
        $this->assertSame('51824753556', $first->organisation_abn);
        $csv = $this->get(route('invoices.export', [$first, 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('GST', $csv);
        $this->get(route('invoices.show', $first))->assertOk()->assertSee('Tax invoice PDF');
    }

    private function submittedWeek(User $user): array
    {
        $job = $this->job();
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Drafting', 'default_billable_rate' => 100])->id]);
        $sheet = TimesheetWeek::create(['user_id' => $user->id, 'week_start' => '2026-01-05', 'status' => 'submitted']);
        $sheet->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-01-05', 'hours' => '2.00',
            'is_billable' => true, 'pay_rate' => 50, 'billable_rate' => 100, 'multiplier' => 1, 'multiply_billable' => false]);

        return [$job, $sheet];
    }

    private function job(string $number = 'J-1'): WorkJob
    {
        return WorkJob::create(['client_id' => Client::create(['name' => 'Client '.$number])->id, 'job_number' => $number, 'name' => 'Survey']);
    }
}
