<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Jobs\JobFinancials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class JobPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_time_tab_lists_timesheet_and_imported_time_with_filters_and_export(): void
    {
        [$manager, $staff, $job, $design, $survey] = $this->job();
        $staffView = $this->actingAs($staff)->get(route('jobs.show', $job))->assertOk();
        $staffView->assertDontSee(route('jobs.time', $job));
        $this->get(route('jobs.time', $job))->assertForbidden();
        $this->get(route('jobs.financials', $job))->assertForbidden();

        $page = $this->actingAs($manager)->get(route('jobs.time', $job))->assertOk();
        $page->assertSee('Façade options')->assertSee('Imported site visit')->assertSee('Imported')->assertSee('INV-000001');
        // Every entry is listed with its status, including the week still awaiting approval.
        $this->assertSame(4, $page->viewData('totals')->entries);
        $this->assertSame(510, (int) $page->viewData('totals')->minutes);
        $this->assertSame(450, (int) $page->viewData('totals')->billable_minutes);
        $page->assertSee('Submitted');

        $this->assertSame(3, $this->get(route('jobs.time', [$job, 'source' => 'timesheet']))->viewData('totals')->entries);
        $this->assertSame(1, $this->get(route('jobs.time', [$job, 'task' => $survey->id]))->viewData('totals')->entries);
        $this->assertSame(1, $this->get(route('jobs.time', [$job, 'billable' => '0']))->viewData('totals')->entries);
        $this->assertSame(1, $this->get(route('jobs.time', [$job, 'from' => '2026-11-25', 'to' => '2026-11-25']))->viewData('totals')->entries);
        $this->assertSame(1, $this->get(route('jobs.time', [$job, 'search' => 'Façade']))->viewData('totals')->entries);
        $sorted = $this->get(route('jobs.time', [$job, 'sort' => 'time', 'direction' => 'asc']))->viewData('rows');
        $this->assertSame([60, 60, 180, 210], collect($sorted->items())->map(fn ($row) => (int) $row->minutes)->all());

        $csv = $this->get(route('jobs.time.export', [$job, 'source' => 'imported']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Imported site visit', $csv);
        $this->assertStringNotContainsString('Façade options', $csv);
    }

    public function test_financials_compare_estimates_actuals_invoiced_and_unbilled(): void
    {
        [$manager, , $job] = $this->job();
        $money = app(JobFinancials::class)->build($job);
        $design = collect($money['tasks'])->firstWhere('name', 'Design · Stage 2');

        $this->assertSame(600, $design['estimated_minutes']);
        $this->assertSame(180000, $design['estimated_cents']);
        // 3.5 h approved timesheet + 1 h imported; 3 h on a submitted week is pending.
        $this->assertSame(270, $design['actual_minutes']);
        $this->assertSame(180, $design['pending_minutes']);
        $this->assertSame(81000, $design['charge_cents']);
        $this->assertSame(63000, $design['invoiced_cents']);
        $this->assertSame(0, $design['unbilled_cents']);
        $this->assertSame(10000, $money['costs']['unbilled_cents']);
        $this->assertSame(69300, $money['invoices']['outstanding_cents']);

        $this->actingAs($manager)->get(route('jobs.financials', $job))->assertOk()
            ->assertSee('Ready to bill')->assertSee('$810.00')->assertSee('$630.00')->assertSee('INV-000001');
        $this->get(route('jobs.expenses.index', $job))->assertOk()->assertSee('Financials');
    }

    public function test_jobs_store_description_dates_category_and_a_client_contact(): void
    {
        [$manager, , $job] = $this->job();
        $contact = $job->client->contacts()->create(['name' => 'Pat Lee']);
        $other = Client::create(['name' => 'Other client'])->contacts()->create(['name' => 'Not theirs']);
        $fields = ['job_number' => $job->job_number, 'name' => 'Fit-out', 'client' => 'harbour co', 'billing_type' => 'time_and_materials',
            'state' => 'active', 'hours_used' => 0, 'show_on_dashboard' => 1, 'description' => 'Full fit-out', 'client_order_number' => 'PO-1',
            'category' => 'Commercial', 'start_date' => '2026-11-01', 'due_date' => '2026-12-31', 'contact_id' => $contact->id];

        $this->actingAs($manager)->get(route('jobs.edit', $job))->assertOk()->assertSee('Pat Lee');
        $this->put(route('jobs.update', $job), $fields)->assertRedirect();
        $job->refresh();
        $this->assertSame(['Full fit-out', 'PO-1', 'Commercial', '2026-12-31', $contact->id],
            [$job->description, $job->client_order_number, $job->category, $job->due_date->toDateString(), $job->contact_id]);
        $this->assertSame(1, Client::where('name', 'like', 'harbour%')->count());
        $this->put(route('jobs.update', $job), ['contact_id' => $other->id] + $fields)->assertRedirect();
        $this->assertNull($job->fresh()->contact_id);
        $this->put(route('jobs.update', $job), ['due_date' => '2026-10-01'] + $fields)->assertSessionHasErrors('due_date');
    }

    private function job(): array
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Morgan Manager', 'base_pay_rate' => 60]);
        $staff = User::factory()->create(['name' => 'Sam Staff', 'base_pay_rate' => 50]);
        $client = Client::create(['name' => 'Harbour Co']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $design = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Design', 'default_billable_rate' => 180])->id,
            'label' => 'Stage 2', 'estimated_hours' => 10]);
        $survey = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Survey', 'default_billable_rate' => 120])->id, 'is_billable' => false]);

        $approved = TimesheetWeek::create(['user_id' => $staff->id, 'week_start' => '2026-11-23', 'status' => 'approved']);
        $entry = $approved->entries()->create(['job_task_id' => $design->id, 'entry_date' => '2026-11-24', 'hours' => '3.50', 'notes' => 'Façade options',
            'is_billable' => true, 'pay_rate' => 50, 'billable_rate' => 180, 'multiplier' => 1, 'multiply_billable' => false]);
        $approved->entries()->create(['job_task_id' => $survey->id, 'entry_date' => '2026-11-25', 'hours' => '1.00',
            'is_billable' => false, 'pay_rate' => 50, 'billable_rate' => 0, 'multiplier' => 1, 'multiply_billable' => false]);
        $pending = TimesheetWeek::create(['user_id' => $manager->id, 'week_start' => '2026-11-30', 'status' => 'submitted']);
        $pending->entries()->create(['job_task_id' => $design->id, 'entry_date' => '2026-11-30', 'hours' => '3.00',
            'is_billable' => true, 'pay_rate' => 60, 'billable_rate' => 180, 'multiplier' => 1, 'multiply_billable' => false]);
        HistoricalTimeEntry::insert(['organisation_id' => 1, 'source_id' => 'wfm-1', 'user_id' => $staff->id, 'job_task_id' => $design->id,
            'entry_date' => '2026-10-01', 'minutes' => 60, 'is_billable' => true, 'notes' => 'Imported site visit', 'created_at' => now()]);

        $invoice = Invoice::create(['work_job_id' => $job->id, 'created_by' => $manager->id, 'request_key' => (string) Str::uuid(), 'number' => 1,
            'client_name' => 'Harbour Co', 'organisation_name' => 'Example studio', 'mode' => 'actual', 'status' => 'approved',
            'invoice_date' => '2026-11-28', 'due_date' => '2026-12-12']);
        $invoice->items()->create(['kind' => 'time', 'job_task_id' => $design->id, 'minutes' => 210, 'unit_cents' => 18000, 'timesheet_entry_id' => $entry->id,
            'description' => 'Design', 'amount_cents' => 63000, 'gst_rate' => 10]);
        $entry->forceFill(['invoice_id' => $invoice->id])->save();
        JobExpense::create(['work_job_id' => $job->id, 'user_id' => $staff->id, 'expense_date' => '2026-11-20', 'description' => 'Prints',
            'cost_amount' => 80, 'billable_amount' => 100, 'is_billable' => true, 'status' => 'approved']);

        return [$manager, $staff, $job, $design, $survey];
    }
}
