<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use App\Services\OrganisationReset;
use App\Services\Timesheets\ImportedTimeCutover;
use App\Services\WorkflowMaxImport;
use App\Services\WorkflowMaxTimeImport;
use App\Support\SetupCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class SetupController extends Controller
{
    public function start()
    {
        if (User::exists() || Organisation::installation()->name !== null) {
            return redirect()->route('login');
        }

        SetupCode::ensure();

        return view('setup.start', ['codeRequired' => SetupCode::required(), 'codePath' => SetupCode::RELATIVE_PATH]);
    }

    public function create(Request $request)
    {
        abort_if(User::exists(), 404);
        $data = $request->validate($this->accountRules() + [
            'organisation' => 'required|string|max:255',
            'setup_code' => 'nullable|string|max:64',
        ]);
        if (! SetupCode::matches($data['setup_code'] ?? null)) {
            throw ValidationException::withMessages(['setup_code' => 'The setup code is incorrect. Copy it from '.SetupCode::RELATIVE_PATH.' on your host.']);
        }

        $owner = DB::transaction(function () use ($data) {
            abort_unless(Organisation::whereKey(1)->whereNull('name')->update(['name' => $data['organisation']]) === 1, 404);
            abort_if(User::exists(), 404);

            return $this->createUser($data, 'admin', Organisation::DEFAULT_ID);
        });
        SetupCode::forget();

        Auth::login($owner);
        $request->session()->regenerate();

        return redirect()->route('setup.team');
    }

    public function team(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('setup.team', [
            'organisation' => Organisation::current(),
            'memberships' => Organisation::current()->memberships()->with('user')->orderBy('id')->paginate(12),
        ]);
    }

    public function nameOrganisation(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['organisation' => 'required|string|max:255']);
        Organisation::whereKey(Organisation::currentId())->whereNull('name')->update(['name' => $data['organisation']]);

        return redirect()->route('setup.team')->with('notice', 'Organisation created.');
    }

    public function addUser(Request $request)
    {
        $this->authorizeAdmin($request);
        abort_if(Organisation::current()->name === null, 409);
        $data = $request->validate($this->accountRules() + ['role' => ['required', Rule::in(['manager', 'staff'])]]);
        DB::transaction(fn () => $this->createUser($data, $data['role'], Organisation::currentId()));

        return redirect()->route('setup.team')->with('notice', 'User created.');
    }

    public function inviteExisting(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['email' => 'required|email|max:255', 'role' => 'required|in:manager,staff']);
        $user = User::whereEmail($data['email'])->where('is_active', true)->first();
        $user?->memberships()->firstOrCreate(['organisation_id' => Organisation::currentId()], ['role' => $data['role']]);

        // The same reply either way, so admins of other organisations cannot probe which emails have accounts.
        return back()->with('notice', 'If an active account uses that email, the invitation is now in its organisation switcher.');
    }

    public function payRate(Request $request, User $user)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['base_pay_rate' => 'required|numeric|decimal:0,2|between:0,99999999.99']);
        $membership = $user->memberships()->accepted()->where('organisation_id', Organisation::currentId())->firstOrFail();
        $membership->update($data);

        return back()->with('notice', 'Base pay rate saved.');
    }

    public function memberRole(Request $request, OrganisationMembership $membership)
    {
        $membership = $this->managedMembership($request, $membership);
        $data = $request->validate(['role' => ['required', Rule::in(OrganisationMembership::ROLES)]]);
        $membership->update($data);

        return back()->with('notice', 'Role updated.');
    }

    public function suspendMember(Request $request, OrganisationMembership $membership)
    {
        $membership = $this->managedMembership($request, $membership);
        abort_unless($membership->accepted_at, 409, 'Cancel the invitation instead.');
        $membership->update(['suspended_at' => $membership->suspended_at ?? now()]);

        return back()->with('notice', 'Access suspended. Their time, leave and pay history is kept.');
    }

    public function reactivateMember(Request $request, OrganisationMembership $membership)
    {
        $membership = $this->managedMembership($request, $membership);
        $membership->update(['suspended_at' => null]);

        return back()->with('notice', 'Access restored.');
    }

    public function cancelInvitation(Request $request, OrganisationMembership $membership)
    {
        $membership = $this->managedMembership($request, $membership);
        abort_if($membership->accepted_at, 409, 'Suspend accepted members instead of removing them.');
        $membership->delete();

        return back()->with('notice', 'Invitation cancelled.');
    }

    public function importPage(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('setup.import', [
            'organisation' => Organisation::current(),
            'resetBlocker' => app(OrganisationReset::class)->blocker(),
            'connection' => \App\Models\WorkflowMaxConnection::first(),
            'sqlite' => DB::connection()->getDriverName() === 'sqlite',
        ]);
    }

    public function preview(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        abort_if(Organisation::current()->name === null, 409);
        $path = $this->uploadPath($request);
        [$tables, $unknown] = $this->readExport($import, $path);
        try {
            $plan = $import->preview($tables, $request->user(), $this->staffMapping($request));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }
        $request->session()->put('workflowmax_preview', ['organisation_id' => Organisation::currentId(), 'hash' => hash_file('sha256', $path), 'expires' => now()->addMinutes(20)->timestamp]);

        return response()->json($plan + ['deferred' => $unknown, 'can_import' => $import->canImport()]);
    }

    public function import(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        $path = $this->uploadPath($request);
        $preview = $request->session()->get('workflowmax_preview');
        if (! $preview || ($preview['organisation_id'] ?? null) !== Organisation::currentId() || $preview['expires'] < now()->timestamp || ! hash_equals($preview['hash'], hash_file('sha256', $path))) {
            throw ValidationException::withMessages(['archive' => 'Preview this archive before importing it.']);
        }

        [$tables] = $this->readExport($import, $path);
        try {
            $result = $import->store($tables, $request->user(), $this->staffMapping($request));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }

        $request->session()->forget('workflowmax_preview');
        $created = array_sum(array_map(fn ($outcomes) => $outcomes['created'] ?? 0, $result['counts']));
        $moved = app(ImportedTimeCutover::class)->apply();
        $request->session()->flash('notice', number_format($created).' WorkflowMax records imported.'.($moved['moved'] || $moved['kept'] ? ' '.$this->cutoverSummary($moved) : ''));

        return response()->json(['redirect' => route('jobs.index')]);
    }

    /** The day the organisation switched from WorkflowMax: imported time from then on moves onto timesheets. */
    public function cutover(Request $request, ImportedTimeCutover $cutover)
    {
        $this->authorizeAdmin($request);
        $date = $request->validate(['time_cutover' => 'nullable|date_format:Y-m-d'])['time_cutover'] ?? null;
        $organisation = Organisation::current();
        $organisation->update(['settings' => array_replace($organisation->settings ?? [], ['time_cutover' => $date])]);
        // Settings are read through the membership loaded with the request, so hand it the saved copy.
        $request->attributes->get('organisation_membership')?->setRelation('organisation', $organisation);
        if (! $date) {
            return back()->with('notice', 'Switch-over date cleared. Time already moved onto timesheets stays there.');
        }
        $result = $cutover->apply();

        return back()->with('notice', 'Switch-over date saved. '.$this->cutoverSummary($result));
    }

    private function cutoverSummary(array $result): string
    {
        $text = number_format($result['moved']).' imported '.($result['moved'] === 1 ? 'entry' : 'entries').' moved onto timesheets.';
        if ($result['kept']) {
            $text .= ' '.number_format($result['kept']).' stayed as history because their timesheets are submitted or approved, or the dates are locked.';
        }

        return $text;
    }

    public function reset(Request $request, OrganisationReset $reset)
    {
        $this->authorizeAdmin($request);
        $organisation = Organisation::current();
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $request->validate([
            'confirm' => ['required', 'string', fn ($attribute, $value, $fail) => trim($value) === $organisation->name ? null : $fail('Type the organisation name exactly to confirm.')],
            'backed_up' => $sqlite ? 'nullable' : 'accepted',
        ], ['backed_up.accepted' => 'Confirm you have a current database backup.']);

        try {
            if ($reason = $reset->blocker()) {
                throw new RuntimeException($reason);
            }
            $backup = $reset->backup();
            $counts = $reset->run();
        } catch (RuntimeException $exception) {
            return back()->withErrors(['confirm' => $exception->getMessage()]);
        }
        $request->session()->forget(['workflowmax_preview', 'workflowmax_time_preview']);
        $summary = collect($counts)->filter()->map(fn ($count, $label) => number_format($count).' '.$label)->join(', ');

        return redirect()->route('setup.import-page')->with('notice', 'Reset complete'.($summary ? ': removed '.$summary : '').'.'
            .($backup ? ' A database backup was saved in '.$backup.'.' : ''));
    }

    public function timeImportPage(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('setup.time-import');
    }

    public function timePreview(Request $request, WorkflowMaxTimeImport $import)
    {
        $this->authorizeAdmin($request);
        $path = $this->uploadPath($request);
        try {
            $preview = $import->prepare($path);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }
        $request->session()->put('workflowmax_time_preview', [
            'organisation_id' => Organisation::currentId(), 'hash' => hash_file('sha256', $path), 'expires' => now()->addMinutes(20)->timestamp,
        ]);

        return response()->json(['counts' => $preview['counts'], 'can_import' => $preview['counts']['ready'] > 0]);
    }

    public function timeImport(Request $request, WorkflowMaxTimeImport $import)
    {
        $this->authorizeAdmin($request);
        $path = $this->uploadPath($request);
        $preview = $request->session()->get('workflowmax_time_preview');
        if (! $preview || $preview['organisation_id'] !== Organisation::currentId()
            || $preview['expires'] < now()->timestamp || ! hash_equals($preview['hash'], hash_file('sha256', $path))) {
            throw ValidationException::withMessages(['archive' => 'Preview this archive before importing historical time.']);
        }

        try {
            $counts = $import->store($path);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }

        $request->session()->forget('workflowmax_time_preview');
        $moved = app(ImportedTimeCutover::class)->apply();
        $request->session()->flash('notice', $counts['ready'].' historical entries imported. '.($counts['unmatched_staff'] + $counts['unmatched_task']).' unmatched entries skipped.'
            .($moved['moved'] || $moved['kept'] ? ' '.$this->cutoverSummary($moved) : ''));

        return response()->json(['redirect' => route('setup.time-import-page')]);
    }

    /** @return array<string, string> WorkflowMax staff ID → member ID, '' to skip */
    private function staffMapping(Request $request): array
    {
        $data = $request->validate(['staff' => 'nullable|array|max:5000', 'staff.*' => ['nullable', 'regex:/^(?:\d{1,18}|create|skip)$/D']]);

        return array_map(fn ($value) => (string) ($value ?? ''), $data['staff'] ?? []);
    }

    private function accountRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'string', 'confirmed', 'min:12', fn ($attribute, $value, $fail) => strlen($value) > 72 ? $fail('Use a password of at most 72 bytes.') : null],
        ];
    }

    private function createUser(array $data, string $role, int $organisationId): User
    {
        $user = new User($data);
        $user->role = $role;
        $user->is_active = true;
        $user->save();
        $user->joinOrganisation($organisationId, $role);

        return $user;
    }

    /** A membership in the current organisation other than the admin's own, so an admin cannot lock themselves out. */
    private function managedMembership(Request $request, OrganisationMembership $membership): OrganisationMembership
    {
        $this->authorizeAdmin($request);
        abort_unless($membership->organisation_id === Organisation::currentId(), 404);
        abort_if($membership->user_id === $request->user()->id, 409, 'Ask another administrator to change your own access.');

        return $membership;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->organisationRole() === 'admin', 403);
    }

    private function uploadPath(Request $request): string
    {
        $request->validate(['archive' => 'required|file|max:20480|mimes:zip']);

        return $request->file('archive')->getPathname();
    }

    private function readExport(WorkflowMaxImport $import, string $path): array
    {
        try {
            return $import->read($path);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }
    }
}
