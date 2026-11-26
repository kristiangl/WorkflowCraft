<?php

namespace App\Http\Middleware;

use App\Services\Updates\Updater;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before the maintenance-mode check so the first request after an in-app update can finish
 * it: run migrations and leave maintenance mode, or restore the previous version.
 */
class CompletePendingUpdate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (is_file(base_path('storage/app/private/updates/pending.json'))
            && app(Updater::class)->completePending() === 'rolled_back') {
            // The files on disk are the previous version again. Send the browser back without
            // loading any more of this version's code.
            header('Location: '.$request->getRequestUri(), true, 303);
            header('Cache-Control: no-store');
            exit;
        }

        return $next($request);
    }
}
