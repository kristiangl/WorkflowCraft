<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganisationSwitchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_switching_and_invitations_respect_organisation_boundaries(): void
    {
        Organisation::whereKey(1)->update(['name' => 'First studio']);
        $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        $staff = User::factory()->create(['is_active' => true, 'role' => 'staff']);
        $data = [
            'job_number' => 'J-1', 'name' => 'First job', 'client' => 'Shared client name', 'billing_type' => 'time_and_materials',
            'state' => 'active', 'hours_used' => 0, 'show_on_dashboard' => true,
        ];

        $this->actingAs($admin)->post(route('jobs.store'), $data)->assertRedirect();
        $first = WorkJob::firstOrFail();
        $this->post(route('organisations.create'), ['name' => 'Second studio'])->assertRedirect(route('setup.team'));
        $second = Organisation::where('name', 'Second studio')->sole();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('First job');
        $this->get(route('jobs.show', $first))->assertNotFound();
        $this->put(route('jobs.update', $first), $data)->assertNotFound();
        $this->post(route('jobs.store'), array_replace($data, [
            'name' => 'Second job', 'manager_id' => $staff->id,
        ]))->assertSessionHasErrors('manager_id');
        $this->post(route('jobs.store'), array_replace($data, ['name' => 'Second job']))->assertRedirect();
        $secondJob = WorkJob::withoutGlobalScope('organisation')->where('organisation_id', $second->id)->sole();
        $this->assertDatabaseCount('clients', 2);
        $this->put(route('setup.pay-rate', $staff), ['base_pay_rate' => 80])->assertNotFound();

        $newAccount = ['name' => 'New Staff', 'email' => 'new@example.test', 'password' => 'Example-pass-123',
            'password_confirmation' => 'Example-pass-123', 'role' => 'staff'];
        $this->post(route('setup.users'), $newAccount)->assertRedirect();
        $newUser = User::whereEmail($newAccount['email'])->sole();
        $this->assertSame($second->id, $newUser->memberships()->sole()->organisation_id);

        $this->post(route('setup.invite-existing'), ['email' => $staff->email, 'role' => 'manager'])->assertRedirect();
        $invitation = $staff->memberships()->where('organisation_id', $second->id)->sole();
        $this->assertNull($invitation->accepted_at);
        $this->post(route('organisations.accept', $invitation))->assertNotFound();

        $this->actingAs($staff)->post(route('organisations.switch', $second))->assertNotFound();
        $this->get(route('organisations.index'))->assertOk()->assertSee('Accept invitation');
        $this->post(route('organisations.accept', $invitation))->assertRedirect(route('dashboard'));
        $response = $this->get(route('dashboard'))->assertOk()->assertSee('Second job')->assertDontSee('First job');
        preg_match('/wire:snapshot="([^"]+)"/', $response->getContent(), $snapshot);
        $this->postJson('/livewire/update', ['components' => [[
            'snapshot' => html_entity_decode($snapshot[1], ENT_QUOTES, 'UTF-8'),
            'updates' => ['search' => 'Second job'],
            'calls' => [],
        ]]])->assertOk()->assertSee('Second job')->assertDontSee('First job');
        $this->get(route('jobs.edit', $secondJob))->assertOk();
        $this->get(route('setup.team'))->assertForbidden();

        $this->post(route('organisations.switch', Organisation::installation()))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('First job')->assertDontSee('Second job');
        $this->get(route('jobs.edit', $first))->assertForbidden();

        $this->actingAs($newUser)->get(route('dashboard'))->assertOk()->assertSee('Second job')->assertDontSee('First job');
    }
}
