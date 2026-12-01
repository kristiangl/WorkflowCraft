<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Middleware\SelectOrganisation;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use App\Models\Client;
use App\Models\WorkJob;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Answer every reset request the same way so the form does not reveal which emails have accounts.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn () => new class implements FailedPasswordResetLinkRequestResponse
        {
            public function toResponse($request)
            {
                return back()->with('status', trans(Password::RESET_LINK_SENT));
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap(['client' => Client::class, 'job' => WorkJob::class]);

        Auth::provider('active-eloquent', fn ($app, $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('is_active', true)));
        Passkeys::authorizeLoginUsing(fn (Request $request, User $user): bool => $user->is_active);

        Fortify::loginView(fn () => User::exists() ? view('login', ['rememberDays' => \App\Http\Middleware\RememberSignIn::days()]) : redirect()->route('setup.start'));
        Fortify::twoFactorChallengeView(fn () => view('security.challenge'));
        Fortify::confirmPasswordView(fn () => view('security.confirm'));
        Fortify::requestPasswordResetLinkView(fn () => view('security.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('security.reset-password', ['request' => $request]));
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by($request->ip()),
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by($request->session()->get('login.id').'|'.$request->ip()));
        // Separate counters per action, so previews never use up the import's allowance.
        foreach (['import-preview' => 30, 'import-run' => 10, 'update-check' => 12, 'update-download' => 6] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($name.'|'.($request->user()?->id ?? $request->ip())));
        }
        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        Livewire::setUpdateRoute(fn ($handle) => Route::post('/livewire/update', $handle)
            ->middleware(['web', 'auth', SelectOrganisation::class, \App\Http\Middleware\RequireTwoFactor::class]));
    }
}
