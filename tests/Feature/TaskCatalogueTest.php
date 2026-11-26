<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_assignments_keep_rate_inheritance_and_reject_cross_job_updates(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $client = Client::create(['name' => 'Acme']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'T-01', 'name' => 'First job']);
        $otherJob = WorkJob::create(['client_id' => $client->id, 'job_number' => 'T-02', 'name' => 'Second job']);
        $taskFields = ['name' => 'Drafting', 'default_billable_rate' => '120.00', 'is_billable' => true, 'is_active' => true];

        $this->actingAs($manager)->post(route('tasks.store'), $taskFields)->assertRedirect(route('tasks.index'));
        $task = Task::firstOrFail();
        $this->get(route('tasks.index'))->assertOk()->assertSee('Drafting');
        $this->post(route('jobs.tasks.store', $job), [
            'task_id' => $task->id, 'label' => 'Stage 1', 'estimated_hours' => '3.50',
        ])->assertRedirect(route('jobs.show', $job).'#tasks');
        $this->post(route('jobs.tasks.store', $job), [
            'task_id' => $task->id, 'label' => 'Stage 2', 'override_billable_rate' => '0',
        ])->assertRedirect();

        $inherited = $job->jobTasks()->where('label', 'Stage 1')->firstOrFail();
        $overridden = $job->jobTasks()->where('label', 'Stage 2')->firstOrFail();
        $this->assertSame('120.00', $inherited->effectiveBillableRate());
        $this->assertSame('0.00', $overridden->effectiveBillableRate());
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Catalogue default')->assertSee('Job override');

        $this->put(route('jobs.tasks.update', [$otherJob, $overridden]), [
            'is_complete' => true,
        ])->assertNotFound();
        $this->put(route('jobs.tasks.update', [$job, $overridden]), [
            'override_billable_rate' => '145.00', 'is_complete' => true,
        ])->assertRedirect();
        $this->assertSame('145.00', $overridden->fresh()->effectiveBillableRate());
        $this->assertTrue($overridden->fresh()->is_complete);

        $this->put(route('tasks.update', $task), array_replace($taskFields, [
            'default_billable_rate' => '130.00', 'is_active' => false,
        ]))->assertRedirect();
        $this->assertSame('130.00', $inherited->fresh()->effectiveBillableRate());
        $this->post(route('jobs.tasks.store', $job), ['task_id' => $task->id])->assertSessionHasErrors('task_id');

        $this->put(route('tasks.update', $task), array_replace($taskFields, ['is_billable' => false]))->assertRedirect();
        $this->assertSame('0.00', $overridden->fresh()->effectiveBillableRate());

        $this->actingAs($staff)->get(route('tasks.index'))->assertForbidden();
        $this->post(route('jobs.tasks.store', $job), ['task_id' => $task->id])->assertForbidden();
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Drafting')->assertDontSee('Charge-out rate');
    }
}
