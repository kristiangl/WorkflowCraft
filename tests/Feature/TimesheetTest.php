<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Task;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimesheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_week_can_be_returned_corrected_and_approved_with_snapshotted_rates(): void
    {
        $staff = User::factory()->create(['is_active' => true, 'base_pay_rate' => 40]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $client = Client::create(['name' => 'Example client']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'W-1', 'name' => 'Survey', 'hours_used' => 8, 'budget_hours' => 10, 'timesheet_budget_from' => '2026-01-07']);
        $task = Task::create(['name' => 'Site work', 'default_billable_rate' => 100]);
        $assignment = $job->jobTasks()->create(['task_id' => $task->id, 'override_billable_rate' => 125]);
        $date = '2026-01-06';
        $fields = ['job_task_id' => $assignment->id, 'entry_date' => $date, 'hours' => '2.50',
            'multiplier' => '1.50', 'multiply_billable' => false];

        $this->actingAs($staff)->get(route('timesheets.index', ['week' => $date]))->assertOk()->assertSee('Site work');
        $this->post(route('timesheets.store'), $fields)->assertRedirect(route('timesheets.index', ['week' => '2026-01-05']));
        $this->post(route('timesheets.store'), array_replace($fields, ['hours' => '23']))->assertSessionHasErrors('hours');
        $this->post(route('timesheets.store'), array_replace($fields, ['entry_date' => '2026-01-07']))->assertRedirect();
        $this->assertDatabaseCount('timesheet_weeks', 1);
        $sheet = TimesheetWeek::firstOrFail();
        $entry = TimesheetEntry::firstOrFail();
        // Staff cannot set their own pay multiplier; the submitted 1.50 is ignored.
        $this->assertSame('1.00', $entry->multiplier);
        $this->assertSame('100.00', $entry->labourCost());
        $this->assertSame('312.50', $entry->chargeOut());
        $this->post(route('timesheets.submit', $sheet))->assertRedirect();
        $this->put(route('timesheets.adjust', [$sheet, $entry]), ['multiplier' => '1.50', 'multiply_billable' => false, 'is_ordinary' => true])->assertForbidden();
        $this->put(route('timesheets.update', $entry), $fields)->assertConflict();
        $this->get(route('timesheets.queue'))->assertForbidden();
        $this->assertSame(8.0, $job->fresh()->budgetHoursUsed());

        $this->actingAs($admin)->get(route('timesheets.queue'))->assertOk()->assertSee($staff->name);
        $this->put(route('timesheets.update', $entry), $fields)->assertNotFound();
        $this->get(route('timesheets.review', $sheet))->assertOk()->assertSee('Review decision')->assertSee('Save pay settings');
        $this->put(route('timesheets.adjust', [$sheet, $entry]), ['multiplier' => '1.50', 'multiply_billable' => false, 'is_ordinary' => true])->assertRedirect();
        $this->assertSame('150.00', $entry->fresh()->labourCost());
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'returned'])->assertSessionHasErrors('review_note');
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'returned', 'review_note' => 'Please check billing.'])->assertRedirect();
        $this->put(route('setup.pay-rate', $staff), ['base_pay_rate' => 60])->assertRedirect();
        $assignment->update(['override_billable_rate' => 180]);

        $this->actingAs($staff->fresh())->get(route('timesheets.index', ['week' => $date]))->assertOk()->assertSee('Please check billing.');
        $this->put(route('timesheets.update', $entry), array_replace($fields, ['multiply_billable' => true, 'multiplier' => '9.99']))->assertRedirect();
        $this->assertSame('312.50', $entry->fresh()->chargeOut());
        $this->assertSame('150.00', $entry->fresh()->labourCost());
        $this->post(route('timesheets.submit', $sheet))->assertRedirect();
        $this->actingAs($admin)->put(route('timesheets.adjust', [$sheet, $entry]), ['multiplier' => '1.50', 'multiply_billable' => true, 'is_ordinary' => true])->assertRedirect();
        $this->assertSame('468.75', $entry->fresh()->chargeOut());
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $sheet->fresh()->status);
        $this->get(route('timesheets.queue', ['status' => 'approved']))->assertOk()->assertSee($staff->name);
        $this->assertSame(10.5, $job->fresh()->budgetHoursUsed());
        $this->assertSame(105, $job->fresh()->budgetPercent());
        $this->assertSame(1, WorkJob::overHoursBudget()->count());
        $this->get(route('dashboard'))->assertOk()->assertSee('10.5 / 10 h');
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('8 h starting + 2.5 h approved');
        $job->update(['timesheet_budget_from' => null]);
        $this->assertSame(8.0, $job->fresh()->budgetHoursUsed());
        $this->assertSame(0, WorkJob::overHoursBudget()->count());
        $this->actingAs($staff)->delete(route('timesheets.delete', $entry))->assertConflict();

        $this->actingAs($admin)->post(route('timesheets.decide', $sheet), ['decision' => 'reopened'])->assertSessionHasErrors('review_note');
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'reopened', 'review_note' => 'Wrong job.'])->assertRedirect();
        $this->assertSame('returned', $sheet->fresh()->status);
        $this->post(route('timesheets.decide', $sheet), ['decision' => 'reopened', 'review_note' => 'Again.'])->assertConflict();
        $this->actingAs($staff)->delete(route('timesheets.delete', $entry))->assertRedirect();
    }

    public function test_the_entry_form_picks_a_job_then_its_task_and_books_leave(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        $staff = User::factory()->create(['is_active' => true, 'base_pay_rate' => 40]);
        $client = Client::create(['name' => 'Example client']);
        $first = WorkJob::create(['client_id' => $client->id, 'job_number' => 'W-1', 'name' => 'Survey']);
        $second = WorkJob::create(['client_id' => $client->id, 'job_number' => 'W-2', 'name' => 'Fit-out']);
        $first->jobTasks()->create(['task_id' => Task::create(['name' => 'Site work'])->id]);
        $second->jobTasks()->create(['task_id' => Task::create(['name' => 'Drafting'])->id]);

        $page = $this->actingAs($staff)->get(route('timesheets.index'))->assertOk();
        $page->assertSee('W-1 · Survey')->assertSee('<option value="leave"', false)->assertSee('data-job="'.$second->id.'"', false)->assertSee('Add time or leave');

        // Leave goes through the same form, can be booked later in the week, and shows on the timesheet.
        $this->post(route('timesheets.store'), ['job_id' => 'leave', 'leave_type' => 'annual', 'entry_date' => '2026-11-27', 'hours' => '7.60'])
            ->assertRedirect(route('timesheets.index', ['week' => '2026-11-23']));
        $leave = \App\Models\LeaveRequest::sole();
        $this->assertSame(['annual', '7.60', 'submitted', $staff->id], [$leave->leave_type, number_format($leave->hours, 2), $leave->status, $leave->user_id]);
        $this->assertDatabaseCount('timesheet_entries', 0);
        $this->get(route('timesheets.index'))->assertSee('Annual leave')->assertSee('+ 7.60 h leave');
        $this->post(route('timesheets.store'), ['job_id' => 'leave', 'leave_type' => 'holiday', 'entry_date' => '2026-11-27', 'hours' => '1'])->assertSessionHasErrors('leave_type');

        // Only the requester can withdraw it, and only before review.
        $other = User::factory()->create(['is_active' => true]);
        $this->actingAs($other)->delete(route('leave.cancel', $leave))->assertForbidden();
        $this->actingAs($staff)->delete(route('leave.cancel', $leave))->assertRedirect();
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_future_time_follows_the_organisation_setting(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        $staff = User::factory()->create(['is_active' => true]);
        $job = WorkJob::create(['client_id' => Client::create(['name' => 'Example client'])->id, 'job_number' => 'W-1', 'name' => 'Survey']);
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Site work'])->id]);
        $entry = ['job_id' => $job->id, 'job_task_id' => $assignment->id, 'entry_date' => '2026-11-27', 'hours' => '2'];

        // Allowed by default, up to the end of the week shown.
        $this->actingAs($staff)->get(route('timesheets.index'))->assertSee('data-time-max="2026-11-29"', false);
        $this->post(route('timesheets.store'), $entry)->assertSessionHasNoErrors();
        $this->get(route('timesheets.index', ['week' => '2026-11-30']))->assertDontSee('<option value="leave" selected', false);

        \App\Models\Organisation::whereKey(1)->update(['settings' => ['future_time' => false]]);
        $this->get(route('timesheets.index'))->assertSee('data-time-max="2026-11-25"', false);
        $this->post(route('timesheets.store'), $entry)->assertSessionHasErrors('entry_date');
        $this->post(route('timesheets.store'), ['entry_date' => '2026-11-25'] + $entry)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('timesheet_entries', 2);
    }
}
