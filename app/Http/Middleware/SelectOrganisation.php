<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SelectOrganisation
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_active, 403);
        $memberships = $request->user()->memberships()->accepted()->with('organisation');
        $selected = (clone $memberships)->where('organisation_id', $request->session()->get('organisation_id'))->first()
            ?? $memberships->orderBy('organisation_id')->first();
        abort_unless($selected, 403, 'No accepted organisation membership.');

        $request->attributes->set('organisation_membership', $selected);
        $request->session()->put('organisation_id', $selected->organisation_id);

        return $next($request);
    }
}
