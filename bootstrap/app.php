<?php

use App\Http\Middleware\CompletePendingUpdate;
use App\Http\Middleware\SelectOrganisation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CompletePendingUpdate::class);
        $middleware->web(append: [\App\Http\Middleware\RememberSignIn::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, SelectOrganisation::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'recovery_code', 'credential']);
        // A form left open past the session's life fails its CSRF check. Send people back to it with what they typed
        // (a remembered sign-in has already started a fresh session) instead of showing "Page expired".
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $exception, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->isMethodSafe()) {
                return null;
            }

            return redirect()->back()->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password', 'code', 'recovery_code', 'credential']))
                ->with('notice', 'Your session had expired, so nothing was saved. Check the form and submit it again.');
        });
    })->create();
