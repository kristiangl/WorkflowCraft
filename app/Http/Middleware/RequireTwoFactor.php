<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When an organisation requires two-step sign-in, members without an authenticator app or a passkey
 * can only reach the pages that set one up, sign out or switch organisation.
 */
class RequireTwoFactor
{
    private const ALLOWED = ['account.security', 'two-factor.*', 'passkey.*', 'password.confirm*', 'logout', 'organisations.*',
        'user-password.update', 'user-profile-information.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! Organisation::option('require_two_factor') || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }
        if ($user->two_factor_confirmed_at || $user->passkeys()->exists()) {
            return $next($request);
        }

        $message = 'This organisation requires an authenticator app or a passkey. Set one up to continue.';
        if ($request->expectsJson()) {
            abort(403, $message);
        }

        return redirect()->route('account.security')->with('notice', $message);
    }
}
