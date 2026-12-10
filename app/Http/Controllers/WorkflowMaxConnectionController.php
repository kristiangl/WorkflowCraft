<?php

namespace App\Http\Controllers;

use App\Models\WorkflowMaxConnection;
use App\Services\WorkflowMaxApi\WorkflowMaxApiException;
use App\Services\WorkflowMaxApi\WorkflowMaxClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Connects an organisation to its WorkflowMax account through the WorkflowMax API (OAuth 2.0). */
class WorkflowMaxConnectionController extends Controller
{
    public function credentials(Request $request)
    {
        $this->admin($request);
        $connection = WorkflowMaxConnection::first();
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._~-]+$/'],
            'client_secret' => [$connection ? 'nullable' : 'required', 'string', 'max:1000'],
        ], ['client_id.regex' => 'Paste the Client ID exactly as WorkflowMax shows it.']);

        $connection ??= new WorkflowMaxConnection;
        $changed = $connection->exists && ($connection->client_id !== $data['client_id'] || filled($data['client_secret'] ?? null));
        $connection->client_id = $data['client_id'];
        if (filled($data['client_secret'] ?? null)) {
            $connection->client_secret = $data['client_secret'];
        }
        if ($changed) {
            // New app details mean the old sign-in no longer applies.
            $connection->forceFill(['access_token' => null, 'refresh_token' => null, 'expires_at' => null, 'refresh_expires_at' => null, 'account_id' => null, 'account_name' => null, 'connected_at' => null]);
        }
        $connection->save();

        return redirect()->route('setup.import-page')->withFragment('workflowmax-api')->with('notice', 'WorkflowMax app details saved. Now connect to WorkflowMax.');
    }

    public function connect(Request $request)
    {
        $this->admin($request);
        $connection = WorkflowMaxConnection::firstOrFail();
        $state = Str::random(40);
        $request->session()->put('workflowmax_oauth_state', $state);

        return redirect()->away((new WorkflowMaxClient($connection))->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $this->admin($request);
        $expected = $request->session()->pull('workflowmax_oauth_state');
        $back = redirect()->route('setup.import-page')->withFragment('workflowmax-api');
        if ($request->filled('error')) {
            return $back->withErrors(['workflowmax' => 'WorkflowMax didn’t connect: '.mb_substr((string) ($request->query('error_description') ?: $request->query('error')), 0, 200)]);
        }
        if (! is_string($expected) || ! hash_equals($expected, (string) $request->query('state')) || ! is_string($request->query('code'))) {
            return $back->withErrors(['workflowmax' => 'That WorkflowMax sign-in didn’t come from this page. Choose Connect to WorkflowMax again.']);
        }
        $connection = WorkflowMaxConnection::firstOrFail();
        try {
            (new WorkflowMaxClient($connection))->exchange($request->query('code'), $request->user()->id);
        } catch (WorkflowMaxApiException $exception) {
            return $back->withErrors(['workflowmax' => $exception->getMessage()]);
        }

        return $back->with('notice', 'Connected to WorkflowMax'.($connection->account_name ? ' ('.$connection->account_name.')' : '').'.');
    }

    public function test(Request $request)
    {
        $this->admin($request);
        $connection = WorkflowMaxConnection::firstOrFail();
        try {
            $me = (new WorkflowMaxClient($connection))->get('me');
        } catch (WorkflowMaxApiException $exception) {
            return back()->withErrors(['workflowmax' => $exception->getMessage()]);
        }
        $user = $me['User']['Name'] ?? $me['user']['name'] ?? null;

        return back()->with('notice', 'WorkflowMax connection works'.($connection->account_name ? ': '.$connection->account_name : '').($user ? ', signed in as '.$user : '').'.');
    }

    public function disconnect(Request $request)
    {
        $this->admin($request);
        WorkflowMaxConnection::query()->delete();

        return redirect()->route('setup.import-page')->withFragment('workflowmax-api')->with('notice', 'WorkflowMax disconnected and its app details removed.');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->organisationRole() === 'admin', 403);
    }
}
