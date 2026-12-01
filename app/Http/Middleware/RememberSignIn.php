<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Applies the installation's "Keep me signed in" length to the sign-in routes. */
class RememberSignIn
{
    private const ROUTES = ['login.store', 'two-factor.login.store', 'passkey.login'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('post') && $request->routeIs(...self::ROUTES)) {
            $days = self::days();
            if ($days > 0) {
                Auth::guard('web')->setRememberDuration($days * 1440);
            } else {
                $request->merge(['remember' => false]);
                $request->session()->put('login.remember', false);
            }
        }

        return $next($request);
    }

    /** Days a remembered sign-in lasts; 0 when the option is turned off. */
    public static function days(): int
    {
        try {
            return max(0, (int) Organisation::installation()->setting('remember_days'));
        } catch (\Throwable) {
            return (int) Organisation::SETTINGS['remember_days'];
        }
    }
}
