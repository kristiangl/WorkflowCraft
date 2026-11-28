<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Services\Updates\Updater;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class UpdateController extends Controller
{
    public function index(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);
        $checkFailed = null;
        try {
            $latest = $updater->latest();
            if ($latest === null) {
                $checkFailed = 'GitHub did not return a usable release. Releases must be tagged like v1.2.3.';
            }
        } catch (RuntimeException $exception) {
            $latest = null;
            $checkFailed = $exception->getMessage();
        } catch (Throwable) {
            $latest = null;
            $checkFailed = 'The release check failed. Try again shortly.';
        }

        return view('updates.index', [
            'current' => $updater->currentVersion(),
            'latest' => $latest,
            'checkFailed' => $checkFailed,
            'blockers' => $updater->blockers(),
            'state' => $updater->state(),
            'result' => $updater->result(),
            'backupRoot' => $updater->backupRoot(),
        ]);
    }

    public function check(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);
        try {
            $updater->latest(true);
        } catch (Throwable) {
            // The page reports the failed check.
        }

        return redirect()->route('updates.index');
    }

    public function download(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);
        $data = $request->validate(['tag' => ['required', 'regex:/^v\d+\.\d+\.\d+$/D']]);

        return $this->step(fn () => $updater->download($data['tag']));
    }

    public function extract(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);

        return $this->step(fn () => $updater->extract());
    }

    public function install(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);
        // Built before the swap: afterwards the files on disk belong to the new version.
        $payload = json_encode(['redirect' => route('updates.index')]);
        try {
            $updater->install();
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if (app()->runningUnitTests()) {
            return response($payload, 200, ['Content-Type' => 'application/json']);
        }
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo $payload;
        exit;
    }

    public function cancel(Request $request, Updater $updater)
    {
        $this->authorizeInstallationAdmin($request);
        $updater->cancel();

        return redirect()->route('updates.index')->with('notice', 'The prepared update was removed.');
    }

    private function step(callable $callback)
    {
        try {
            return response()->json($callback());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    /** Updates change every organisation on the installation, so only its first organisation's admins may run them. */
    private function authorizeInstallationAdmin(Request $request): void
    {
        abort_unless($request->user()->organisationRole() === 'admin' && Organisation::currentId() === Organisation::DEFAULT_ID, 403);
    }
}
