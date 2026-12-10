<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkflowMaxConnection;
use App\Services\WorkflowMaxApi\WorkflowMaxClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class WorkflowMaxConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function jwt(array $claims): string
    {
        $part = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $part(['alg' => 'RS256']).'.'.$part($claims).'.signature';
    }

    public function test_an_admin_connects_with_oauth_and_the_tokens_are_kept_encrypted(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        \App\Models\Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $this->actingAs($staff)->put(route('setup.workflowmax.credentials'), ['client_id' => 'abc', 'client_secret' => 'shh'])->assertForbidden();

        $page = $this->actingAs($admin)->get(route('setup.import-page'))->assertOk()->assertSee('WorkflowMax API connection');
        $page->assertSee('http://localhost/setup/import/workflowmax/callback');
        $this->put(route('setup.workflowmax.credentials'), ['client_id' => 'client-123', 'client_secret' => 'top-secret'])->assertSessionHasNoErrors();
        $this->assertNotSame('top-secret', DB::table('workflowmax_connections')->value('client_secret'));

        $redirect = $this->post(route('setup.workflowmax.connect'))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith(WorkflowMaxClient::AUTHORIZE_URL.'?', $redirect);
        $this->assertSame(['code', 'client-123', 'http://localhost/setup/import/workflowmax/callback', 'openid email profile workflowmax offline_access', 'consent'],
            [$query['response_type'], $query['client_id'], $query['redirect_uri'], $query['scope'], $query['prompt']]);

        // A callback without the matching state is refused.
        $this->get(route('setup.workflowmax.callback', ['code' => 'x', 'state' => 'wrong']))->assertSessionHasErrors('workflowmax');

        Http::fake([
            WorkflowMaxClient::TOKEN_URL => Http::response(['access_token' => $this->jwt(['sub' => 'u1', 'org_ids' => ['org-777']]), 'refresh_token' => 'refresh-1', 'expires_in' => 1800]),
            WorkflowMaxClient::API_URL.'me' => Http::response(['User' => ['UUID' => 'u1', 'Name' => 'Pat Example'], 'Organization' => ['Name' => 'Example Architects']]),
        ]);
        $redirect = $this->post(route('setup.workflowmax.connect'))->headers->get('Location');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
        $this->get(route('setup.workflowmax.callback', ['code' => 'auth-code', 'state' => $query['state']]))
            ->assertSessionHas('notice', 'Connected to WorkflowMax (Example Architects).');

        Http::assertSent(fn (Request $request) => $request->url() === WorkflowMaxClient::TOKEN_URL
            && $request['grant_type'] === 'authorization_code' && $request['code'] === 'auth-code' && $request['client_secret'] === 'top-secret'
            && $request['redirect_uri'] === 'http://localhost/setup/import/workflowmax/callback');
        Http::assertSent(fn (Request $request) => $request->url() === WorkflowMaxClient::API_URL.'me'
            && $request->header('account-id') === ['org-777'] && str_starts_with($request->header('Authorization')[0], 'Bearer '));
        $connection = WorkflowMaxConnection::sole();
        $this->assertTrue($connection->connected());
        $this->assertSame(['org-777', 'Example Architects', $admin->id], [$connection->account_id, $connection->account_name, $connection->connected_by]);
        $this->assertNotSame('refresh-1', DB::table('workflowmax_connections')->value('refresh_token'));
        $this->get(route('setup.import-page'))->assertSee('Connected to Example Architects');
        $this->post(route('setup.workflowmax.test'))->assertSessionHas('notice', 'WorkflowMax connection works: Example Architects, signed in as Pat Example.');

        $this->delete(route('setup.workflowmax.disconnect'))->assertRedirect();
        $this->assertDatabaseCount('workflowmax_connections', 0);
    }

    public function test_the_client_refreshes_expired_tokens_waits_out_rate_limits_and_reads_every_page(): void
    {
        Sleep::fake();
        $connection = new WorkflowMaxConnection(['client_id' => 'client-123', 'client_secret' => 'top-secret']);
        $connection->forceFill(['access_token' => 'old', 'refresh_token' => 'refresh-1', 'expires_at' => now()->subMinute(), 'account_id' => 'org-777'])->save();
        $limited = true;
        Http::fake([
            WorkflowMaxClient::TOKEN_URL => Http::response(['access_token' => $this->jwt(['orgId' => 'org-777']), 'refresh_token' => 'refresh-2', 'expires_in' => 1800]),
            WorkflowMaxClient::API_URL.'clients*' => function (Request $request) use (&$limited) {
                if ($limited) {
                    $limited = false;

                    return Http::response([], 429, ['Retry-After' => '7']);
                }

                return Http::response(['data' => (int) $request['page'] === 1 ? [['uuid' => 'a'], ['uuid' => 'b']] : [['uuid' => 'c']], 'total' => 3]);
            },
        ]);

        $rows = iterator_to_array((new WorkflowMaxClient($connection))->each('clients', ['status' => 'active,archived'], 'pageSize', 2), false);

        $this->assertSame(['a', 'b', 'c'], array_column($rows, 'uuid'));
        Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 7, 1);
        Http::assertSent(fn (Request $request) => $request->url() === WorkflowMaxClient::TOKEN_URL && $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'refresh-1');
        $this->assertSame('refresh-2', $connection->fresh()->refresh_token);
        $this->assertSame('org-777', WorkflowMaxClient::organisationId($this->jwt(['org_id' => 'org-777'])));
        $this->assertNull(WorkflowMaxClient::organisationId('not-a-token'));
    }
}
