<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\User;
use App\Services\WorkflowMaxImport;
use App\Services\WorkflowMaxTimeImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SetupController extends Controller
{
    public function start()
    {
        if (User::exists() || Organisation::installation()->name !== null) {
            return redirect()->route('login');
        }

        return view('setup.start');
    }

    public function create(Request $request)
    {
        abort_if(User::exists(), 404);
        $data = $request->validate($this->accountRules() + [
            'organisation' => 'required|string|max:255',
        ]);

        $owner = DB::transaction(function () use ($data) {
            abort_unless(Organisation::whereKey(1)->whereNull('name')->update(['name' => $data['organisation']]) === 1, 404);
            abort_if(User::exists(), 404);

            return $this->createUser($data, 'admin');
        });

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
        DB::transaction(fn () => $this->createUser($data, $data['role']));

        return redirect()->route('setup.team')->with('notice', 'User created.');
    }

    public function inviteExisting(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['email' => 'required|email|max:255', 'role' => 'required|in:manager,staff']);
        $user = User::whereEmail($data['email'])->where('is_active', true)->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'An active account with that email was not found.']);
        }

        $user->memberships()->firstOrCreate(['organisation_id' => Organisation::currentId()], ['role' => $data['role']]);

        return back()->with('notice', 'The invitation is available in the account’s organisation switcher.');
    }

    public function payRate(Request $request, User $user)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['base_pay_rate' => 'required|numeric|decimal:0,2|between:0,99999999.99']);
        $membership = $user->memberships()->accepted()->where('organisation_id', Organisation::currentId())->firstOrFail();
        DB::transaction(function () use ($membership, $user, $data) {
            $membership->update($data);
            if ($membership->organisation_id === Organisation::DEFAULT_ID) {
                $user->base_pay_rate = $data['base_pay_rate'];
                $user->saveQuietly();
            }
        });

        return back()->with('notice', 'Base pay rate saved.');
    }

    public function importPage(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('setup.import', ['organisation' => Organisation::current()]);
    }

    public function preview(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        abort_if(Organisation::current()->name === null, 409);
        $path = $this->uploadPath($request);
        [$data, $files] = $this->readExport($import, $path);
        $request->session()->put('workflowmax_preview', ['organisation_id' => Organisation::currentId(), 'hash' => hash_file('sha256', $path), 'expires' => now()->addMinutes(20)->timestamp]);

        return response()->json(['counts' => array_map('count', $data), 'deferred' => $files, 'can_import' => $import->canImport()]);
    }

    public function import(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        $path = $this->uploadPath($request);
        $preview = $request->session()->get('workflowmax_preview');
        if (! $preview || ($preview['organisation_id'] ?? null) !== Organisation::currentId() || $preview['expires'] < now()->timestamp || ! hash_equals($preview['hash'], hash_file('sha256', $path))) {
            throw ValidationException::withMessages(['archive' => 'Preview this archive before importing it.']);
        }

        [$data] = $this->readExport($import, $path);
        try {
            $import->store($data);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }

        $request->session()->forget('workflowmax_preview');
        $request->session()->flash('notice', 'WorkflowMax records imported.');

        return response()->json(['redirect' => route('jobs.index')]);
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
        $request->session()->flash('notice', $counts['ready'].' historical entries imported. '.($counts['unmatched_staff'] + $counts['unmatched_task']).' unmatched entries skipped.');

        return response()->json(['redirect' => route('setup.time-import-page')]);
    }

    private function accountRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'string', 'confirmed', 'min:12', fn ($attribute, $value, $fail) => strlen($value) > 72 ? $fail('Use a password of at most 72 bytes.') : null],
        ];
    }

    private function createUser(array $data, string $role): User
    {
        $user = new User($data);
        $user->role = $role;
        $user->is_active = true;
        if (Organisation::currentId() === Organisation::DEFAULT_ID) {
            $user->save();
        } else {
            $user->saveQuietly();
            $user->memberships()->create(['organisation_id' => Organisation::currentId(), 'role' => $role, 'accepted_at' => now()]);
        }

        return $user;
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
