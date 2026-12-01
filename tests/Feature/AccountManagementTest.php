<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_change_roles_and_suspend_access_but_not_their_own(): void
    {
        Organisation::installation()->update(['name' => 'Example Design']);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $mine = $admin->memberships()->sole();
        $theirs = $staff->memberships()->sole();

        $this->actingAs($staff)->put(route('setup.member-role', $theirs), ['role' => 'admin'])->assertForbidden();
        $this->actingAs($admin)->put(route('setup.member-role', $mine), ['role' => 'staff'])->assertConflict();
        $this->post(route('setup.member-suspend', $mine))->assertConflict();
        $this->put(route('setup.member-role', $theirs), ['role' => 'manager'])->assertRedirect();
        $this->assertSame('manager', $theirs->fresh()->role);

        $this->post(route('setup.member-suspend', $theirs))->assertRedirect();
        $this->assertNotNull($theirs->fresh()->suspended_at);
        $this->get(route('setup.team'))->assertOk()->assertSee('Suspended');
        $this->actingAs($staff)->get(route('dashboard'))->assertForbidden();

        $this->actingAs($admin)->post(route('setup.member-reactivate', $theirs))->assertRedirect();
        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
    }

    public function test_invitations_do_not_reveal_whether_an_account_exists(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('organisations.create'), ['name' => 'Second workspace'])->assertRedirect();
        $existing = User::factory()->create();

        $this->post(route('setup.invite-existing'), ['email' => 'nobody@example.test', 'role' => 'staff'])
            ->assertSessionHasNoErrors()->assertSessionHas('notice');
        $this->post(route('setup.invite-existing'), ['email' => $existing->email, 'role' => 'staff'])
            ->assertSessionHasNoErrors()->assertSessionHas('notice');
        $invite = OrganisationMembership::whereNull('accepted_at')->sole();
        $this->delete(route('setup.member-cancel', $invite))->assertRedirect();
        $this->assertModelMissing($invite);
    }

    public function test_password_reset_is_available_without_revealing_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->get(route('login'))->assertOk()->assertSee('Forgot your password?');
        $this->post(route('password.email'), ['email' => 'nobody@example.test'])->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->get(route('password.reset', $notification->token))->assertOk();
            $this->post(route('password.update'), ['token' => $notification->token, 'email' => $user->email,
                'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
            $this->post(route('password.update'), ['token' => $notification->token, 'email' => $user->email,
                'password' => 'A-new-password-123', 'password_confirmation' => 'A-new-password-123'])->assertRedirect();

            return true;
        });
        $this->assertTrue(Hash::check('A-new-password-123', $user->fresh()->password));
    }

    public function test_people_update_their_own_profile_and_password(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('account.security'))->assertOk()->assertSee('Change password');
        $this->get(route('account.index'))->assertOk()->assertSee('Save profile')->assertSee('Switch organisation');
        $this->get(route('templates.index'))->assertOk()->assertSee('Invoice Word template');
        $this->get(route('settings.edit'))->assertOk()->assertSee('Payment advice')->assertSee('Australia/Perth');

        $this->put(route('user-profile-information.update'), ['name' => 'New Name', 'email' => 'new@example.test'])
            ->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
        $this->put(route('user-profile-information.update'), ['name' => 'New Name', 'email' => $user->email])->assertRedirect();
        $this->assertSame('New Name', $user->fresh()->name);
        $this->put(route('user-profile-information.update'), ['name' => 'New Name', 'email' => 'new@example.test', 'current_password' => 'password'])
            ->assertRedirect();
        $this->assertSame('new@example.test', $user->fresh()->email);

        $this->put(route('user-password.update'), ['current_password' => 'wrong', 'password' => 'A-new-password-123',
            'password_confirmation' => 'A-new-password-123'])->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'A-new-password-123',
            'password_confirmation' => 'A-new-password-123'])->assertRedirect();
        $this->assertTrue(Hash::check('A-new-password-123', $user->fresh()->password));
    }
}
