<?php

namespace App\Providers;

use App\Http\Middleware\SelectOrganisation;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('active-eloquent', fn ($app, $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('is_active', true)));
        Passkeys::authorizeLoginUsing(fn (Request $request, User $user): bool => $user->is_active);

        Fortify::loginView(fn () => User::exists() ? view('login') : redirect()->route('setup.start'));
        Fortify::twoFactorChallengeView(fn () => view('security.challenge'));
        Fortify::confirmPasswordView(fn () => view('security.confirm'));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by($request->ip()),
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by($request->session()->get('login.id').'|'.$request->ip()));
        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        Livewire::setUpdateRoute(fn ($handle) => Route::post('/livewire/update', $handle)
            ->middleware(['web', 'auth', SelectOrganisation::class]));
    }
}
