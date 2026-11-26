<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_end_includes_carry_over_and_reservations_prevent_double_billing(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $staff = User::factory()->create(['is_active' => true]);
        $job = $this->job('time_and_materials');
        $task = Task::create(['name' => 'Drafting']);
        $assignment = $job->jobTasks()->create(['task_id' => $task->id]);
        $approved = TimesheetWeek::create(['user_id' => $staff->id, 'week_start' => '2026-01-05', 'status' => 'approved']);
        $entry = $approved->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-01-05', 'hours' => '2.50',
            'is_billable' => true, 'pay_rate' => 50, 'billable_rate' => 120, 'multiplier' => 1, 'multiply_billable' => false]);
        $fields = ['work_job_id' => $job->id, 'user_id' => $staff->id, 'description' => 'Parking',
            'status' => 'approved', 'is_billable' => true, 'cost_amount' => 10, 'billable_amount' => '15.15'];
        $expense = JobExpense::create($fields + ['expense_date' => '2026-02-28']);
        $future = JobExpense::create($fields + ['expense_date' => '2026-03-01']);
        JobExpense::create(array_replace($fields, ['expense_date' => '2026-02-28', 'status' => 'submitted']));
        $dates = ['invoice_date' => '2026-03-01', 'due_date' => '2026-03-15', 'gst_rate' => 10];
        $batch = $dates + ['month' => '2026-02', 'job_ids' => [$job->id]];

        $this->actingAs($manager)->get(route('jobs.invoice.create', [$job, 'cutoff' => '2026-02-28']))
            ->assertOk()->assertSee('1 time entries and 1 expenses');
        $this->post(route('invoices.batch'), $batch)->assertRedirect(route('invoices.index'));
        $invoice = Invoice::sole();
        $this->assertSame(['subtotal' => 31515, 'gst' => 3152, 'total' => 34667], $invoice->totals());
        $this->assertSame($invoice->id, $entry->fresh()->invoice_id);
        $this->assertSame($invoice->id, $expense->fresh()->invoice_id);
        $this->assertNull($future->fresh()->invoice_id);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('346.67');
        $this->post(route('invoices.batch'), $batch)->assertRedirect();
        $this->assertDatabaseCount('invoices', 1);

        $this->post(route('invoices.transition', $invoice), ['decision' => 'void'])->assertRedirect();
        $this->assertNull($entry->fresh()->invoice_id);
        $this->assertNull($expense->fresh()->invoice_id);
        $this->assertDatabaseCount('invoice_items', 2);

        $this->post(route('invoices.batch'), $batch)->assertRedirect();
        $second = Invoice::where('status', 'draft')->sole();
        $this->patch(route('invoices.tax', $second), ['item_id' => $second->items()->whereNotNull('job_expense_id')->sole()->id, 'gst_rate' => 0])->assertRedirect();
        $this->assertSame(3000, $second->fresh()->totals()['gst']);
        $this->post(route('invoices.transition', $second), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('invoices.transition', $second), ['decision' => 'paid'])->assertRedirect();
        $this->assertSame('paid', $second->fresh()->status);
        $this->actingAs($staff)->get(route('invoices.show', $second))->assertForbidden();
    }

    public function test_fixed_milestone_retry_keeps_one_draft(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $job = $this->job('fixed_fee');
        $data = ['request_key' => (string) Str::uuid(), 'invoice_date' => '2026-03-01', 'due_date' => '2026-03-15',
            'gst_rate' => 0, 'milestone' => 'Stage 1', 'amount' => '2000.00'];

        $this->actingAs($manager)->post(route('jobs.invoice.store', $job), $data)->assertRedirect();
        $this->post(route('jobs.invoice.store', $job), $data)->assertRedirect();
        $this->assertSame(200000, Invoice::sole()->totals()['total']);
    }

    private function job(string $mode): WorkJob
    {
        $client = Client::create(['name' => 'Example client']);

        return WorkJob::create(['client_id' => $client->id, 'job_number' => 'AC-1', 'name' => 'Example job', 'billing_type' => $mode]);
    }
}
