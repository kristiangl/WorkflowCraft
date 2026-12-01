<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The office wallboard for a screen nobody signs in on. It is opened with the organisation's wallboard
 * password, which the screen remembers in a cookie until the password changes.
 */
class WallboardController extends Controller
{
    /** How long a screen stays unlocked: about 400 days, the most browsers keep a cookie. */
    private const REMEMBER_MINUTES = 400 * 1440;

    public function show(Request $request, Organisation $organisation)
    {
        $this->available($organisation);
        if (! hash_equals(self::token($organisation), (string) $request->cookie(self::cookie($organisation)))) {
            return response()->view('wallboard.unlock', ['organisation' => $organisation])
                ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
        }

        // Show this organisation's jobs, as a signed-in member would see them.
        $membership = (new OrganisationMembership)->forceFill(['organisation_id' => $organisation->id]);
        $membership->setRelation('organisation', $organisation);
        $request->attributes->set('organisation_membership', $membership);

        return response()->view('wallboard.public', [
            'organisation' => $organisation,
            'refresh' => max(1, (int) $organisation->setting('wallboard_refresh')),
        ])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }

    public function unlock(Request $request, Organisation $organisation)
    {
        $this->available($organisation);
        $password = $request->validate(['password' => 'required|string|max:255'])['password'];
        if (! Hash::check($password, $organisation->setting('wallboard_password'))) {
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }

        return redirect()->route('wallboard.public', $organisation)
            ->withCookie(cookie(self::cookie($organisation), self::token($organisation), self::REMEMBER_MINUTES, httpOnly: true, sameSite: 'lax'));
    }

    /** Changes whenever the password does, so a new password locks every screen. */
    private static function token(Organisation $organisation): string
    {
        return hash_hmac('sha256', 'wallboard|'.$organisation->id.'|'.$organisation->setting('wallboard_password'), (string) config('app.key'));
    }

    private static function cookie(Organisation $organisation): string
    {
        return 'workflowcraft_wallboard_'.$organisation->id;
    }

    private function available(Organisation $organisation): void
    {
        abort_unless($organisation->name !== null && $organisation->setting('wallboard_enabled') && $organisation->setting('wallboard_password'), 404);
    }
}
