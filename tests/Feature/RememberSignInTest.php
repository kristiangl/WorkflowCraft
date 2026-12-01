<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RememberSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_keep_me_signed_in_lasts_for_the_installations_chosen_days(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get(route('login'))->assertOk()->assertSee('Keep me signed in on this device for 30 days');
        $this->assertRememberedFor(30, $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password', 'remember' => '1']));
        $this->post(route('logout'));

        $settings = ['timezone' => 'Australia/Perth', 'invoice_pad' => 6, 'invoice_next' => 1, 'job_auto' => 0, 'job_pad' => 0, 'job_next' => 1,
            'payment_term_days' => 14, 'payment_term_rule' => 'after_invoice', 'timesheet_notes' => 'none', 'cost_markup' => 0, 'time_rounding' => 0,
            'time_format' => 'decimal', 'require_two_factor' => 0];
        $this->actingAs($admin)->get(route('settings.edit'))->assertSee('Keep people signed in for');
        $this->put(route('settings.update'), $settings + ['remember_days' => 400])->assertSessionHasErrors('remember_days');
        $this->put(route('settings.update'), $settings + ['remember_days' => 7])->assertSessionHasNoErrors();
        $this->assertSame(7, Organisation::installation()->setting('remember_days'));

        // Another organisation's admin cannot change the installation's sign-in length.
        $this->post(route('organisations.create'), ['name' => 'Second workspace'])->assertRedirect();
        $this->get(route('settings.edit'))->assertDontSee('Keep people signed in for');
        $this->put(route('settings.update'), $settings + ['remember_days' => 365])->assertSessionHasNoErrors();
        $this->assertSame(7, Organisation::installation()->fresh()->setting('remember_days'));
        $this->post(route('logout'));
        Auth::forgetGuards();

        $this->get(route('login'))->assertSee('for 7 days');
        $this->assertRememberedFor(7, $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password', 'remember' => '1']));
        $this->post(route('logout'));
        Auth::forgetGuards();

        // Turned off: no option on the page, and a submitted one is ignored.
        Organisation::whereKey(1)->update(['settings' => array_replace(Organisation::find(1)->settings ?? [], ['remember_days' => 0])]);
        $this->get(route('login'))->assertDontSee('Keep me signed in');
        $response = $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password', 'remember' => '1']);
        $this->assertAuthenticated();
        $this->assertNull($this->recaller($response));
    }

    private function assertRememberedFor(int $days, $response): void
    {
        $this->assertAuthenticated();
        $cookie = $this->recaller($response);
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays($days)->getTimestamp(), $cookie->getExpiresTime(), 120);
    }

    private function recaller($response): ?\Symfony\Component\HttpFoundation\Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return $cookie;
            }
        }

        return null;
    }
}
