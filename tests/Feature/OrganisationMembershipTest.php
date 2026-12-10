<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganisationMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_an_account_never_changes_organisation_memberships(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'base_pay_rate' => 42.50]);
        $second = DB::table('organisations')->insertGetId(['name' => 'Second workspace']);
        $otherMembership = $user->memberships()->create(['organisation_id' => $second, 'role' => 'staff', 'base_pay_rate' => 20]);

        $user->role = 'manager';
        $user->base_pay_rate = 53;
        $user->save();
        $outsider = User::factory()->make();
        $outsider->save();

        $default = Organisation::installation()->memberships()->where('user_id', $user->id)->sole();
        $this->assertSame('admin', $default->role);
        $this->assertSame('42.50', $default->base_pay_rate);
        $this->assertSame('staff', $otherMembership->fresh()->role);
        $this->assertSame(0, $outsider->memberships()->count());
    }

    public function test_records_cannot_be_created_without_a_selected_organisation(): void
    {
        Organisation::useByDefault(null);

        $this->expectException(\LogicException::class);
        Client::create(['name' => 'Unscoped client']);
    }

    public function test_default_workspace_queries_ignore_records_owned_by_another_organisation(): void
    {
        $user = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $second = DB::table('organisations')->insertGetId(['name' => 'Second workspace']);
        $client = DB::table('clients')->insertGetId(['name' => 'Other client', 'organisation_id' => $second]);
        $job = DB::table('work_jobs')->insertGetId([
            'client_id' => $client,
            'name' => 'Other workspace job',
            'job_number' => 'OTHER-1',
            'organisation_id' => $second,
        ]);
        DB::table('tasks')->insert(['name' => 'Other task', 'organisation_id' => $second]);
        DB::table('timesheet_weeks')->insert([
            'user_id' => $user->id,
            'week_start' => '2026-11-23',
            'status' => 'submitted',
            'organisation_id' => $second,
        ]);

        $this->assertSame(0, Client::count());
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Other workspace job');
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('tasks.index'))->assertOk()->assertDontSee('Other task');
        $this->get(route('timesheets.queue'))->assertOk()->assertSee('No submitted timesheets to display.');
    }

    public function test_existing_record_creation_paths_use_default_organisation(): void
    {
        $user = User::factory()->create();
        $client = Client::create(['name' => 'Example client']);
        $task = Task::create(['name' => 'Example task']);
        $job = WorkJob::create(['job_number' => 'EX-1', 'name' => 'Example job', 'client_id' => $client->id]);
        $sheet = TimesheetWeek::create(['user_id' => $user->id, 'week_start' => '2026-11-23']);

        foreach ([$client, $task, $job, $sheet] as $record) {
            $this->assertEquals(Organisation::DEFAULT_ID, $record->fresh()->organisation_id);
        }
    }
}
