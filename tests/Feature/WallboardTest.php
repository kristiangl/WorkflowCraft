<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WallboardTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = ['timezone' => 'Australia/Perth', 'invoice_pad' => 6, 'invoice_next' => 1, 'job_auto' => 0, 'job_pad' => 0, 'job_next' => 1,
        'payment_term_days' => 14, 'payment_term_rule' => 'after_invoice', 'timesheet_notes' => 'none', 'cost_markup' => 0, 'time_rounding' => 0,
        'time_format' => 'decimal', 'require_two_factor' => 0];

    public function test_an_office_screen_opens_the_wallboard_with_a_remembered_password(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['name' => 'Harbour Co']);
        WorkJob::create(['client_id' => $client->id, 'job_number' => 'WC-1', 'name' => 'Harbour fit-out', 'show_on_dashboard' => true, 'state' => 'active']);
        $url = route('wallboard.public', 1);

        $this->get($url)->assertNotFound();
        $this->actingAs($admin)->put(route('settings.update'), self::SETTINGS + ['wallboard_enabled' => 1])->assertSessionHasErrors('wallboard_password');
        $this->put(route('settings.update'), self::SETTINGS + ['wallboard_enabled' => 1, 'wallboard_password' => 'office-screen', 'wallboard_refresh' => 10])
            ->assertSessionHasNoErrors();
        $this->get(route('settings.edit'))->assertSee($url);
        $this->post(route('logout'));
        \Illuminate\Support\Facades\Auth::forgetGuards();

        $this->get($url)->assertOk()->assertSee('Wallboard password')->assertDontSee('Harbour fit-out');
        $this->post(route('wallboard.unlock', 1), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $unlocked = $this->post(route('wallboard.unlock', 1), ['password' => 'office-screen'])->assertRedirect($url);
        $cookie = collect($unlocked->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'workflowcraft_wallboard_1');
        $this->assertGreaterThan(now()->addDays(390)->getTimestamp(), $cookie->getExpiresTime());

        $board = $this->withUnencryptedCookie('workflowcraft_wallboard_1', $cookie->getValue())->get($url)->assertOk()
            ->assertSee('Harbour fit-out')->assertSee('refreshes every 10 minutes')->assertDontSee('wire:poll', false)->assertDontSee('← Overview');
        $this->assertGuest();

        // A new password locks the screen again; turning the wallboard off hides it.
        $settings = Organisation::find(1)->settings;
        Organisation::whereKey(1)->update(['settings' => array_replace($settings, ['wallboard_password' => bcrypt('new-password')])]);
        $this->withUnencryptedCookie('workflowcraft_wallboard_1', $cookie->getValue())->get($url)->assertOk()->assertDontSee('Harbour fit-out');
        Organisation::whereKey(1)->update(['settings' => array_replace($settings, ['wallboard_enabled' => false])]);
        $this->get($url)->assertNotFound();
    }
}
