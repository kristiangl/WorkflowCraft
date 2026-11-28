<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganisationController extends Controller
{
    public function index(Request $request)
    {
        return view('setup.organisations', [
            'memberships' => $request->user()->memberships()->with('organisation')->orderBy('organisation_id')->get(),
        ]);
    }

    public function switch(Request $request, Organisation $organisation)
    {
        abort_unless($request->user()->memberships()->active()->where('organisation_id', $organisation->id)->exists(), 404);
        $this->activate($request, $organisation->id);

        return redirect()->route('dashboard');
    }

    public function accept(Request $request, OrganisationMembership $membership)
    {
        abort_unless($membership->user_id === $request->user()->id, 404);
        $membership->update(['accepted_at' => $membership->accepted_at ?? now()]);
        $this->activate($request, $membership->organisation_id);

        return redirect()->route('dashboard')->with('notice', 'Organisation joined.');
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
        $data = $request->validate(['name' => 'required|string|max:255']);
        $organisation = DB::transaction(function () use ($request, $data) {
            $organisation = new Organisation;
            $organisation->name = $data['name'];
            $organisation->save();
            $request->user()->memberships()->create([
                'organisation_id' => $organisation->id, 'role' => 'admin', 'accepted_at' => now(),
            ]);

            return $organisation;
        });
        $this->activate($request, $organisation->id);

        return redirect()->route('setup.team')->with('notice', 'Organisation created.');
    }

    public function details(Request $request)
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
        $request->merge(['abn' => preg_replace('/\s+/', '', (string) $request->input('abn')) ?: null]);
        $data = $request->validate([
            'abn' => ['nullable', 'digits:11', function ($attribute, $value, $fail) {
                if (! self::validAbn($value)) {
                    $fail('Enter a valid 11-digit ABN.');
                }
            }],
            'address' => 'nullable|string|max:500',
            'payment_instructions' => 'nullable|string|max:1000',
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
        ]);
        Organisation::current()->update($data);

        return redirect()->route('templates.index')->with('notice', 'Organisation details saved.');
    }

    /** The ABR checksum: subtract 1 from the first digit, weight each digit, and the sum must divide by 89. */
    public static function validAbn(string $abn): bool
    {
        if (! preg_match('/^\d{11}$/D', $abn)) {
            return false;
        }
        $weights = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];
        $sum = 0;
        foreach (str_split($abn) as $index => $digit) {
            $sum += ((int) $digit - ($index === 0 ? 1 : 0)) * $weights[$index];
        }

        return $sum % 89 === 0;
    }

    private function activate(Request $request, int $organisationId): void
    {
        $request->session()->put('organisation_id', $organisationId);
        $request->session()->forget(['workflowmax_preview', 'workflowmax_time_preview', 'url.intended']);
        $request->session()->regenerate();
    }
}
