<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_sign_in(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_admin_can_create_a_job_and_staff_can_add_status_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->post(route('jobs.store'), [
            'job_number' => 'WC-0001',
            'name' => 'Depot inspection',
            'client' => 'Acme',
            'billing_type' => 'time_and_materials',
            'state' => 'active',
            'budget_hours' => 10,
            'hours_used' => 12,
            'show_on_dashboard' => true,
        ])->assertRedirect();

        $job = WorkJob::firstOrFail();
        $this->assertEquals(120, $job->budgetPercent());

        $this->actingAs($staff)->get(route('jobs.edit', $job))->assertForbidden();
        foreach (['Site visit' => 'Inspection scheduled', 'Ready to invoice' => 'Report issued'] as $status => $note) {
            $this->post(route('jobs.post-update', $job), ['status_label' => $status, 'note' => $note])
                ->assertRedirect(route('jobs.show', $job));
        }

        $this->get(route('jobs.show', $job))->assertOk()
            ->assertSeeInOrder(['Report issued', 'Inspection scheduled']);
        $this->get(route('dashboard'))->assertOk()->assertSee('Report issued')->assertDontSee('Inspection scheduled');
        $this->get(route('wallboard'))->assertOk()->assertSee('wire:poll.60s.keep-alive', false);
        Livewire::test(\App\Livewire\JobBoard::class)
            ->set('filter', 'Site visit')
            ->assertDontSee('Depot inspection')
            ->set('filter', 'Ready to invoice')
            ->assertSee('Depot inspection')
            ->set('search', 'no such job')
            ->assertDontSee('Depot inspection');
    }
}
