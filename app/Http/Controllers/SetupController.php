<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\User;
use App\Services\WorkflowMaxImport;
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

        return view('setup.start', ['tokenRequired' => ! in_array(config('app.env'), ['local', 'testing'], true)]);
    }

    public function create(Request $request)
    {
        abort_if(User::exists(), 404);
        $data = $request->validate($this->accountRules() + [
            'organisation' => 'required|string|max:255',
            'setup_token' => 'nullable|string|max:255',
        ]);

        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $token = (string) config('workflow.setup_token');
            abort_if(strlen($token) < 32, 503, 'Set WORKFLOW_SETUP_TOKEN before running setup.');
            if (! hash_equals($token, $data['setup_token'] ?? '')) {
                throw ValidationException::withMessages(['setup_token' => 'The installation key is incorrect.']);
            }
        }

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
            'organisation' => Organisation::installation(),
            'users' => User::orderBy('name')->paginate(12),
        ]);
    }

    public function nameOrganisation(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['organisation' => 'required|string|max:255']);
        Organisation::whereKey(1)->whereNull('name')->update(['name' => $data['organisation']]);

        return redirect()->route('setup.team')->with('notice', 'Organisation created.');
    }

    public function addUser(Request $request)
    {
        $this->authorizeAdmin($request);
        abort_if(Organisation::installation()->name === null, 409);
        $data = $request->validate($this->accountRules() + ['role' => ['required', Rule::in(['manager', 'staff'])]]);
        $this->createUser($data, $data['role']);

        return redirect()->route('setup.team')->with('notice', 'User created.');
    }

    public function importPage(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('setup.import', ['organisation' => Organisation::installation()]);
    }

    public function preview(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        abort_if(Organisation::installation()->name === null, 409);
        $path = $this->uploadPath($request);
        [$data, $files] = $this->readExport($import, $path);
        $request->session()->put('workflowmax_preview', ['hash' => hash_file('sha256', $path), 'expires' => now()->addMinutes(20)->timestamp]);

        return response()->json(['counts' => array_map('count', $data), 'deferred' => $files, 'can_import' => $import->canImport()]);
    }

    public function import(Request $request, WorkflowMaxImport $import)
    {
        $this->authorizeAdmin($request);
        $path = $this->uploadPath($request);
        $preview = $request->session()->get('workflowmax_preview');
        if (! $preview || $preview['expires'] < now()->timestamp || ! hash_equals($preview['hash'], hash_file('sha256', $path))) {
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
        $user->save();

        return $user;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->role === 'admin', 403);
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
