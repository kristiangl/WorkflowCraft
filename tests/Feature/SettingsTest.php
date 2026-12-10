<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $overrides = []): array
    {
        return array_replace([
            'abn' => '', 'address' => '', 'timezone' => 'Australia/Perth', 'payment_instructions' => 'BSB 000-000',
            'invoice_prefix' => '{FY}-', 'invoice_pad' => 4, 'invoice_next' => 583,
            'job_auto' => 1, 'job_prefix' => '', 'job_pad' => 0, 'job_next' => 370,
            'payment_term_days' => 20, 'payment_term_rule' => 'following_month', 'payment_advice_heading' => 'EFT payments to',
            'timesheet_notes' => 'task', 'invoiced_job_state' => 'completed', 'cost_markup' => 10,
            'time_rounding' => 6, 'time_format' => 'clock', 'wip_lock_date' => '', 'period_lock_date' => '', 'require_two_factor' => 0,
        ], $overrides);
    }

    public function test_numbering_terms_notes_and_job_state_shape_new_invoices(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put(route('settings.update'), $this->settings(['invoice_pad' => 11]))->assertSessionHasErrors('invoice_pad');
        $this->put(route('settings.update'), $this->settings(['timesheet_period' => 'fortnightly', 'timesheet_anchor' => '2026-12-09']))->assertSessionHasErrors('timesheet_anchor');
        $this->put(route('settings.update'), $this->settings(['timesheet_period' => 'fortnightly', 'timesheet_anchor' => '2026-12-07']))->assertSessionHasNoErrors();
        $this->assertSame(['fortnightly', '2026-12-07'], [\App\Models\Organisation::find(1)->setting('timesheet_period'), \App\Models\Organisation::find(1)->setting('timesheet_anchor')]);
        $this->put(route('settings.update'), $this->settings())->assertRedirect(route('settings.edit'));
        $this->get(route('settings.edit'))->assertOk()->assertSee('EFT payments to');
        $this->assertSame('2027-01-20', Organisation::dueDateFor('2026-12-03'));

        // Automatic job numbers continue from 370 and skip numbers already used.
        $client = Client::create(['name' => 'Harbour Co']);
        WorkJob::create(['client_id' => $client->id, 'job_number' => '370', 'name' => 'Existing']);
        $this->post(route('jobs.store'), ['job_number' => '', 'name' => 'Next job', 'client' => 'Harbour Co', 'billing_type' => 'time_and_materials',
            'state' => 'active', 'hours_used' => 0, 'show_on_dashboard' => 1])->assertRedirect();
        $job = WorkJob::where('name', 'Next job')->sole();
        $this->assertSame('371', $job->job_number);
        $this->assertSame(372, Organisation::current()->setting('job_next'));

        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Design', 'default_billable_rate' => 180])->id]);
        $week = TimesheetWeek::create(['user_id' => $admin->id, 'week_start' => '2026-11-23', 'status' => 'approved']);
        $week->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-11-24', 'hours' => '2.00', 'notes' => 'Façade options',
            'is_billable' => true, 'pay_rate' => 50, 'billable_rate' => 180, 'multiplier' => 1, 'multiply_billable' => false]);
        Invoice::create(['work_job_id' => $job->id, 'created_by' => $admin->id, 'request_key' => (string) Str::uuid(), 'reference' => '2627-0583',
            'client_name' => 'Harbour Co', 'organisation_name' => 'Example studio', 'mode' => 'actual', 'status' => 'void',
            'invoice_date' => '2026-11-01', 'due_date' => '2026-11-15']);
        $this->post(route('jobs.invoice.store', $job), ['invoice_date' => '2026-11-30', 'due_date' => '2026-12-20', 'gst_rate' => 10,
            'request_key' => (string) Str::uuid(), 'cutoff_date' => '2026-11-30'])->assertRedirect();
        $invoice = Invoice::where('status', 'draft')->sole();
        $this->assertSame('2627-0584', $invoice->number());
        $this->assertSame('Design – Façade options', $invoice->items()->sole()->description);

        $this->post(route('invoices.transition', $invoice), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('completed', $job->fresh()->state);
        $this->get(route('invoices.preview', $invoice))->assertOk()->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertSee('class="sheet"', false)->assertSee('2627-0584');
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee(route('invoices.preview', $invoice));
    }

    public function test_rounding_markup_and_lock_dates(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put(route('settings.update'), $this->settings(['wip_lock_date' => '2026-10-31', 'period_lock_date' => '2026-10-31']))->assertRedirect();
        $job = WorkJob::create(['client_id' => Client::create(['name' => 'Harbour Co'])->id, 'job_number' => '1', 'name' => 'Fit-out', 'billing_type' => 'fixed_fee']);
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Design', 'default_billable_rate' => 180])->id]);

        // 1.21 h is 72.6 minutes, rounded up to 78 minutes (1.30 h) in 6-minute units.
        $this->post(route('timesheets.store'), ['job_task_id' => $assignment->id, 'entry_date' => '2026-11-24', 'hours' => '1.21'])->assertRedirect();
        $this->assertSame('1.30', TimesheetEntry::sole()->hours);
        $this->post(route('timesheets.store'), ['job_task_id' => $assignment->id, 'entry_date' => '2026-10-30', 'hours' => '1'])
            ->assertSessionHasErrors('entry_date');

        $this->post(route('jobs.expenses.store', $job), ['expense_date' => '2026-11-20', 'description' => 'Prints', 'cost_amount' => '100', 'is_billable' => 1])->assertRedirect();
        $this->assertSame('110.00', JobExpense::sole()->billable_amount);
        $this->post(route('jobs.expenses.store', $job), ['expense_date' => '2026-10-20', 'description' => 'Old', 'cost_amount' => '5', 'is_billable' => 0])
            ->assertSessionHasErrors('expense_date');

        $fields = ['invoice_date' => '2026-10-15', 'due_date' => '2026-11-15', 'gst_rate' => 10, 'request_key' => (string) Str::uuid(), 'milestone' => 'Stage 1', 'amount' => '100'];
        $this->post(route('jobs.invoice.store', $job), $fields)->assertSessionHasErrors('invoice_date');
        $this->assertSame(0, Invoice::count());
        $this->get(route('jobs.time', $job))->assertOk()->assertSee('1:18');
    }

    public function test_members_must_set_up_two_step_sign_in_when_required(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create();
        $this->actingAs($admin)->put(route('settings.update'), $this->settings(['require_two_factor' => 1]))->assertRedirect(route('settings.edit'));
        // The admin who switched it on is sent to set up their own second step too.
        $this->get(route('settings.edit'))->assertRedirect(route('account.security'));

        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('account.security'));
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('account.security'))->assertOk()
            ->assertSee('requires an authenticator app or a passkey');
        $this->getJson(route('jobs.index'))->assertForbidden();

        $staff->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->get(route('dashboard'))->assertOk();
    }
}
