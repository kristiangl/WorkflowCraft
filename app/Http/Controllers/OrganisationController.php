<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        abort_unless($request->user()->memberships()->accepted()->where('organisation_id', $organisation->id)->exists(), 404);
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

    private function activate(Request $request, int $organisationId): void
    {
        $request->session()->put('organisation_id', $organisationId);
        $request->session()->forget(['workflowmax_preview', 'workflowmax_time_preview', 'url.intended']);
        $request->session()->regenerate();
    }
}
