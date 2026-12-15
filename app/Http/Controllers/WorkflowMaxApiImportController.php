<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\WorkflowMaxConnection;
use App\Services\Timesheets\ImportedTimeCutover;
use App\Services\WorkflowMaxApi\WorkflowMaxApiException;
use App\Services\WorkflowMaxApi\WorkflowMaxDownload;
use App\Services\WorkflowMaxApi\WorkflowMaxTables;
use App\Services\WorkflowMaxImport;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Imports straight from the WorkflowMax API: download in short steps, preview with the staff list, then import.
 * The download is kept on the server between steps and deleted once it has been imported.
 */
class WorkflowMaxApiImportController extends Controller
{
    public function download(Request $request)
    {
        $download = $this->downloader($request);
        @set_time_limit(WorkflowMaxDownload::BUDGET + 150);
        try {
            return response()->json($download->step($request->boolean('restart')));
        } catch (WorkflowMaxApiException $exception) {
            throw ValidationException::withMessages(['workflowmax' => $exception->getMessage().' Select Preview import to carry on from where it stopped.']);
        }
    }

    public function preview(Request $request, WorkflowMaxImport $import)
    {
        $download = $this->downloader($request);
        abort_if(Organisation::current()->name === null, 409);
        $state = $download->finished() ?? throw ValidationException::withMessages(['workflowmax' => 'Download from WorkflowMax first.']);
        @set_time_limit(300);
        try {
            $plan = $import->preview((new WorkflowMaxTables)->from($state['data']), $request->user(), $this->staffMapping($request));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['workflowmax' => $exception->getMessage()]);
        }
        $plan['warnings'] = array_values(array_unique(array_merge($state['warnings'] ?? [], $plan['warnings'])));
        $request->session()->put('workflowmax_api_preview', [
            'organisation_id' => Organisation::currentId(), 'fingerprint' => $download->fingerprint(), 'expires' => now()->addMinutes(30)->timestamp,
        ]);

        return response()->json($plan + ['deferred' => 0, 'can_import' => $import->canImport(), 'downloaded' => $state['finished_at']]);
    }

    public function import(Request $request, WorkflowMaxImport $import)
    {
        $download = $this->downloader($request);
        $preview = $request->session()->get('workflowmax_api_preview');
        $state = $download->finished();
        if (! $state || ! $preview || $preview['organisation_id'] !== Organisation::currentId() || $preview['expires'] < now()->timestamp
            || ! hash_equals($preview['fingerprint'] ?? '', $download->fingerprint() ?? '')) {
            throw ValidationException::withMessages(['workflowmax' => 'Preview the import before running it.']);
        }

        @set_time_limit(300);
        try {
            $result = $import->store((new WorkflowMaxTables)->from($state['data']), $request->user(), $this->staffMapping($request));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['workflowmax' => $exception->getMessage()]);
        }

        $request->session()->forget('workflowmax_api_preview');
        $download->forget();
        app(ImportedTimeCutover::class)->apply();
        // Records not changed here after this point follow WorkflowMax on the next resync.
        WorkflowMaxConnection::first()?->forceFill(['last_synced_at' => now()])->save();
        $time = $result['counts']['time'] ?? [];
        $placed = ($time['created'] ?? 0) + ($time['moved'] ?? 0);
        $billed = $result['counts']['time_invoiced']['created'] ?? 0;
        $created = array_sum(array_map(fn ($outcomes) => $outcomes['created'] ?? 0, array_diff_key($result['counts'], array_flip(['time', 'time_invoiced', 'timesheets']))));
        $updated = array_sum(array_map(fn ($outcomes) => $outcomes['updated'] ?? 0, array_intersect_key($result['counts'], array_flip(['jobs', 'invoices', 'time']))));
        $request->session()->flash('notice', 'WorkflowMax import finished: '.number_format($created).' new records, and '.number_format($placed).' time entries on timesheets'
            .($billed ? ', '.number_format($billed).' of them linked to their invoices' : '').'.'
            .($updated ? ' '.number_format($updated).' jobs, invoices and time entries were updated from WorkflowMax.' : ''));

        return response()->json(['redirect' => route('setup.import-page')]);
    }

    private function downloader(Request $request): WorkflowMaxDownload
    {
        abort_unless($request->user()->is_active && $request->user()->organisationRole() === 'admin', 403);
        $connection = WorkflowMaxConnection::first();
        if (! $connection?->connected()) {
            throw ValidationException::withMessages(['workflowmax' => 'Connect to WorkflowMax first.']);
        }

        return new WorkflowMaxDownload($connection);
    }

    /** @return array<string, string> WorkflowMax staff ID → member ID, 'create', or '' to skip */
    private function staffMapping(Request $request): array
    {
        $data = $request->validate(['staff' => 'nullable|array|max:5000', 'staff.*' => ['nullable', 'regex:/^(?:\d{1,18}|create|skip)$/D']]);

        return array_map(fn ($value) => (string) ($value ?? ''), $data['staff'] ?? []);
    }
}
