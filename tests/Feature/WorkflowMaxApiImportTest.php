<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\TimesheetEntry;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkflowMaxConnection;
use App\Models\WorkJob;
use App\Services\WorkflowMaxApi\WorkflowMaxClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class WorkflowMaxApiImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    /** What the fake API serves; changing it between downloads stands for changes made in WorkflowMax. */
    private array $api = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('local');
        Organisation::whereKey(1)->update(['name' => 'Example studio', 'settings' => ['time_cutover' => '2025-06-02']]);
        $this->admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        $this->staff = User::factory()->create(['email' => 'sam@example.test']);
        $connection = new WorkflowMaxConnection(['client_id' => 'client-123', 'client_secret' => 'top-secret']);
        $connection->forceFill(['access_token' => 'token', 'refresh_token' => 'refresh', 'expires_at' => now()->addHour(), 'account_id' => 'org-777', 'connected_at' => now()])->save();
    }

    private function data(): array
    {
        $timesheet = fn (string $id, string $staff, string $date, int $minutes, ?string $invoice) => [
            'uuid' => $id, 'job' => ['uuid' => 'j1', 'jobNumber' => 'J1001'], 'jobTask' => ['uuid' => 'jt1', 'name' => 'Design'],
            'staff' => ['uuid' => $staff, 'firstName' => 'Former', 'lastName' => 'Person'], 'time' => $minutes, 'date' => $date.'T00:00:00',
            'note' => "Entry {$id}", 'billable' => true,
            'wip' => ['baseRate' => 40, 'chargeRate' => 150, 'invoice' => $invoice ? ['invoiceUUID' => $invoice, 'invoiceTime' => $minutes] : null],
        ];

        return [
            'staff' => [['uuid' => 's1', 'firstName' => 'Sam', 'lastName' => 'Lee', 'currentlyWorking' => true, 'baseRate' => 40, 'contactDetails' => ['email' => 'sam@example.test']]],
            'tasks' => [['uuid' => 't1', 'name' => 'Design', 'billableRate' => 150, 'baseRate' => 0]],
            'job-categories' => [['uuid' => 'c1', 'name' => 'Residential']],
            'clients' => [[
                'uuid' => 'cl1', 'name' => 'River Homes', 'contactDetails' => ['email' => 'accounts@river.test', 'phone' => '08 9000 0000'],
                'addresses' => [['type' => 'Postal', 'address' => '1 Hay St', 'city' => 'Perth', 'state' => 'WA', 'postalCode' => '6000', 'country' => 'Australia']],
                'contacts' => [['uuid' => 'p1', 'firstName' => 'Pat', 'lastName' => 'Lee', 'position' => 'Owner']],
                'billingDetails' => ['taxNumbers' => [['name' => 'ABN', 'number' => '51 824 753 556']]],
            ]],
            'jobs' => ['standard' => [[
                'uuid' => 'j1', 'jobNumber' => 'J1001', 'name' => 'River house', 'clientUUID' => 'cl1', 'clientContactUUID' => 'p1', 'jobCategoryUUID' => 'c1',
                'jobManagerUUID' => 's1', 'startDate' => '2025-01-06T00:00:00', 'budget' => 5000,
                'tasks' => [['uuid' => 'jt1', 'taskUUID' => 't1', 'name' => 'Design', 'billable' => true, 'completed' => false, 'estimatedMinutes' => 600, 'staff' => [['uuid' => 's1', 'allocatedTime' => 600]]]],
                'staffAssigned' => [['uuid' => 's1']],
                'notes' => [['title' => 'Kick-off', 'description' => 'Met the client on site.', 'createdAt' => '2025-01-06T01:00:00Z', 'createdByUUID' => 's1']],
                'costs' => [
                    ['uuid' => 'co1', 'name' => 'Council fee', 'date' => '2025-02-01T00:00:00', 'quantity' => 1, 'unitCost' => 100, 'unitPrice' => 110, 'billable' => true, 'actual' => true],
                    ['uuid' => 'co2', 'name' => 'Quoted survey', 'date' => '2025-02-01T00:00:00', 'quantity' => 1, 'unitCost' => 500, 'unitPrice' => 600, 'billable' => true, 'actual' => false],
                ],
            ]]],
            'invoices' => [[
                'uuid' => 'i1', 'invoiceNumber' => 'INV-0001', 'status' => 'approved', 'clientUUID' => 'cl1', 'date' => '2025-03-01T00:00:00',
                'dueDate' => '2025-03-15T00:00:00', 'mode' => 'actual', 'amountExTax' => 410, 'amountIncTax' => 451, 'amountPaid' => 451,
                'jobs' => [['uuid' => 'j1', 'tasks' => [['uuid' => 'it1', 'taskUUID' => 't1', 'jobTaskUUID' => 'jt1', 'name' => 'Design', 'time' => 120, 'billableRate' => 150, 'amount' => 300, 'tax' => [['taxRate' => 10]]]],
                    'costs' => [['jobCostUUID' => 'co1', 'name' => 'Council fee', 'amount' => 110, 'quantity' => 1, 'unitPrice' => 110, 'tax' => [['taxRate' => 10]]]]]],
                'payments' => [['date' => '2025-03-10T00:00:00', 'amount' => 451, 'reference' => 'EFT']],
            ]],
            'timesheets' => [
                $timesheet('ts1', 's1', '2025-02-03', 120, 'i1'),
                $timesheet('ts2', 's1', '2025-02-04', 60, null),
                $timesheet('ts3', 's1', '2025-06-03', 30, null),
                $timesheet('ts4', 's9', '2025-02-05', 45, null),
            ],
            'invoice_time' => ['i1' => [['uuid' => 'ts1']]],
        ];
    }

    private function fakeApi(array $data, bool $wip = true): void
    {
        $fresh = $this->api === [];
        $this->api = ['data' => $data, 'wip' => $wip];
        if (! $fresh) {
            return;
        }
        Http::fake([WorkflowMaxClient::API_URL.'*' => function (Request $request) {
            ['data' => $data, 'wip' => $wip] = $this->api;
            $url = parse_url($request->url());
            parse_str($url['query'] ?? '', $query);
            $path = substr($url['path'], strlen('/v2/'));
            if ($path === 'timesheets' && ! $wip && isset($query['includes'])) {
                return Http::response(['message' => 'includes=wip is not available'], 400);
            }
            $rows = match ($path) {
                'jobs' => $data['jobs'][$query['status']] ?? [],
                'timesheets' => isset($query['invoice']) ? ($data['invoice_time'][$query['invoice']] ?? []) : array_map(fn ($row) => $wip ? $row : array_diff_key($row, ['wip' => 1]), $data['timesheets']),
                default => $data[$path] ?? [],
            };

            return Http::response(['data' => $rows, 'total' => count($rows)]);
        }]);
    }

    private function download(bool $restart = false): string
    {
        for ($step = 0; $step < 20; $step++) {
            $response = $this->postJson(route('setup.workflowmax.download'), $restart && $step === 0 ? ['restart' => 1] : [])->assertOk();
            if ($response->json('done')) {
                return $response->json('message');
            }
        }
        $this->fail('The download never finished.');
    }

    public function test_the_api_import_puts_time_on_timesheets_linked_to_the_invoices_that_billed_it(): void
    {
        $this->fakeApi($this->data());
        $this->actingAs($this->staff)->postJson(route('setup.workflowmax.download'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('setup.import-page'))->assertOk()->assertSee('Import from WorkflowMax')->assertSee('data-download-url', false);
        $this->postJson(route('setup.workflowmax.preview'))->assertStatus(422)->assertJsonValidationErrors('workflowmax');

        $this->assertSame('Downloaded 1 clients, 1 jobs, 1 invoices and 4 time entries from WorkflowMax.', $this->download());
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'timesheets') && str_contains($request->url(), 'includes=wip') && $request->header('account-id') === ['org-777']);

        $preview = $this->postJson(route('setup.workflowmax.preview'), ['staff' => ['s9' => 'skip']])->assertOk();
        $preview->assertJson(['can_import' => true, 'counts' => [
            'clients' => ['created' => 1], 'contacts' => ['created' => 1], 'client_addresses' => ['created' => 1], 'jobs' => ['created' => 1],
            'job_tasks' => ['created' => 1], 'invoices' => ['created' => 1], 'payments' => ['created' => 1], 'expenses' => ['created' => 1],
            'notes' => ['created' => 1], 'time' => ['created' => 3, 'skipped' => 1], 'time_invoiced' => ['created' => 1], 'timesheets' => ['created' => 2],
        ]]);
        $this->assertSame('Former Person', collect($preview->json('staff'))->firstWhere('source_id', 's9')['name']);
        $this->assertDatabaseCount('timesheet_entries', 0);

        $this->postJson(route('setup.workflowmax.import'), ['staff' => ['s9' => 'skip']])->assertOk()->assertJson(['redirect' => route('setup.import-page')]);
        $this->assertFalse(Storage::disk('local')->exists('workflowmax-api/organisation-1.json.gz'));

        $client = Client::sole();
        $this->assertSame(['accounts@river.test', '51824753556', 'Pat Lee'], [$client->email, $client->abn, $client->contacts()->sole()->name]);
        $job = WorkJob::sole();
        $this->assertSame(['J1001', 'Residential', $this->staff->id], [$job->job_number, $job->category, $job->manager_id]);
        $invoice = Invoice::sole();
        $this->assertSame(['INV-0001', 'paid'], [$invoice->reference, $invoice->status]);
        $this->assertSame(['subtotal' => 41000, 'gst' => 4100, 'total' => 45100], $invoice->totals());
        $this->assertSame($invoice->id, JobExpense::sole()->invoice_id);

        $billed = TimesheetEntry::where('import_source', 'ts1')->sole();
        $this->assertSame([$invoice->id, '2.00', '40.00', '150.00'], [$billed->invoice_id, $billed->hours, $billed->pay_rate, $billed->billable_rate]);
        $this->assertSame(['approved', $this->staff->id], [$billed->week->status, $billed->week->user_id]);
        $unbilled = TimesheetEntry::where('import_source', 'ts2')->sole();
        $this->assertNull($unbilled->invoice_id);
        $this->assertSame($billed->timesheet_week_id, $unbilled->timesheet_week_id);
        $this->assertSame('draft', TimesheetEntry::where('import_source', 'ts3')->sole()->week->status);

        // The unbilled entry is ready to invoice; the billed one isn't offered again.
        [$time] = app(\App\Services\InvoiceBilling::class)->eligible($job, '2025-12-31');
        $this->assertSame(['ts2'], $time->pluck('import_source')->all());

        // Importing again matches everything and adds nothing.
        $this->download(true);
        $again = $this->postJson(route('setup.workflowmax.preview'), ['staff' => ['s9' => 'skip']])->assertOk();
        $again->assertJson(['counts' => ['clients' => ['matched' => 1], 'contacts' => ['matched' => 1], 'client_addresses' => ['matched' => 1], 'tasks' => ['matched' => 1],
            'jobs' => ['matched' => 1], 'job_tasks' => ['matched' => 1], 'invoices' => ['matched' => 1], 'expenses' => ['matched' => 1], 'notes' => ['matched' => 1], 'time' => ['matched' => 3, 'skipped' => 1]]]);
        $this->assertArrayNotHasKey('created', $again->json('counts.time'));
    }

    public function test_time_from_an_earlier_export_moves_onto_timesheets_and_invoices_are_looked_up_without_wip_details(): void
    {
        $data = $this->data();
        $this->fakeApi($data, wip: false);
        $this->actingAs($this->admin);
        $this->download();
        $this->postJson(route('setup.workflowmax.preview'))->assertOk();
        $this->postJson(route('setup.workflowmax.import'))->assertOk();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'invoice=i1'));
        $this->assertSame(Invoice::sole()->id, TimesheetEntry::where('import_source', 'ts1')->sole()->invoice_id);

        // Pretend ts2 came in from an export under another ID: it's matched by person, task, date and length, and moved.
        $entry = TimesheetEntry::where('import_source', 'ts2')->sole();
        HistoricalTimeEntry::insert(['organisation_id' => 1, 'source_id' => 'export-row-2', 'user_id' => $this->staff->id, 'job_task_id' => $entry->job_task_id,
            'entry_date' => '2025-02-04', 'minutes' => 60, 'is_billable' => true, 'notes' => 'From the export', 'created_at' => now()]);
        $entry->delete();
        $this->download(true);
        $this->postJson(route('setup.workflowmax.preview'))->assertOk()->assertJson(['counts' => ['time' => ['moved' => 1, 'matched' => 2]]]);
        $this->postJson(route('setup.workflowmax.import'))->assertOk();
        $this->assertDatabaseCount('historical_time_entries', 0);
        $this->assertSame('approved', TimesheetEntry::where('import_source', 'ts2')->sole()->week->status);
        $this->assertSame(2, TimesheetWeek::count());
    }

    public function test_a_resync_brings_in_what_changed_in_workflowmax_since_the_last_import(): void
    {
        $gone = '6f1c2a9e-1111-4c3b-9a55-0d8b1e7f2a10';
        $data = $this->data();
        $data['timesheets'][] = ['uuid' => $gone] + array_diff_key($data['timesheets'][1], ['uuid' => 1]);
        $data['timesheets'][4]['date'] = '2025-02-06T00:00:00';
        $data['invoices'][] = [
            'uuid' => 'i2', 'invoiceNumber' => '', 'status' => 'draft', 'clientUUID' => 'cl1', 'date' => '2025-04-01T00:00:00', 'dueDate' => '2025-04-15T00:00:00',
            'mode' => 'actual', 'amountExTax' => 150, 'amountIncTax' => 165, 'amountPaid' => 0,
            'jobs' => [['uuid' => 'j1', 'tasks' => [['uuid' => 'it2', 'taskUUID' => 't1', 'jobTaskUUID' => 'jt1', 'name' => 'Design', 'time' => 60, 'billableRate' => 150, 'amount' => 150, 'tax' => [['taxRate' => 10]]]]]],
            'payments' => [],
        ];
        $this->fakeApi($data);
        $this->actingAs($this->admin);
        $this->download();
        $this->postJson(route('setup.workflowmax.preview'), ['staff' => ['s9' => 'skip']])->assertOk();
        $this->postJson(route('setup.workflowmax.import'), ['staff' => ['s9' => 'skip']])->assertOk();
        $this->assertNotNull(WorkflowMaxConnection::sole()->synced_at);
        $this->get(route('setup.import-page'))->assertSee('Resync from WorkflowMax')->assertSee('Apply changes')->assertSee('data-fresh', false);
        $draft = Invoice::where('status', 'draft')->sole();
        $this->assertSame(15000, $draft->totals()['subtotal']);
        $job = WorkJob::sole();
        $job->update(['name' => 'Renamed here']);
        $this->download();

        // Meanwhile in WorkflowMax: the job is finished, the client's email changes, the draft is approved with more
        // time and paid, one entry gets longer, one is deleted, and a new one is logged.
        $data['jobs'] = ['completed' => $data['jobs']['standard']];
        $data['clients'][0]['contactDetails']['email'] = 'billing@river.test';
        $data['invoices'][1] = array_replace($data['invoices'][1], ['invoiceNumber' => 'INV-0002', 'status' => 'approved', 'amountExTax' => 300, 'amountIncTax' => 330, 'amountPaid' => 330,
            'payments' => [['date' => '2025-04-20T00:00:00', 'amount' => 330, 'reference' => 'EFT']]]);
        $data['invoices'][1]['jobs'][0]['tasks'][0] = array_replace($data['invoices'][1]['jobs'][0]['tasks'][0], ['time' => 120, 'amount' => 300]);
        $data['timesheets'][1]['time'] = 90;
        $data['timesheets'][1]['wip']['invoice'] = ['invoiceUUID' => 'i2', 'invoiceTime' => 90];
        unset($data['timesheets'][4]);
        $data['timesheets'] = array_values($data['timesheets']);
        $data['timesheets'][] = ['uuid' => 'ts6'] + array_diff_key($data['timesheets'][2], ['uuid' => 1]);
        $data['timesheets'][4]['date'] = '2025-06-04T00:00:00';
        $this->fakeApi($data);

        // A resync downloads again rather than reusing the download that finished above.
        $this->postJson(route('setup.workflowmax.download'), ['fresh' => 1])->assertOk();
        $this->download();
        $preview = $this->postJson(route('setup.workflowmax.preview'), ['staff' => ['s9' => 'skip']])->assertOk();
        $preview->assertJson(['counts' => [
            'clients' => ['updated' => 1], 'jobs' => ['updated' => 1], 'invoices' => ['updated' => 1, 'matched' => 1], 'payments' => ['created' => 1],
            'time' => ['updated' => 1, 'removed' => 1, 'created' => 1, 'matched' => 2, 'skipped' => 1],
        ]]);
        $this->assertSame('1.00', TimesheetEntry::where('import_source', 'ts2')->sole()->hours);
        $this->postJson(route('setup.workflowmax.import'), ['staff' => ['s9' => 'skip']])->assertOk();

        $this->assertSame('billing@river.test', Client::sole()->email);
        $job->refresh();
        $this->assertSame(['completed', 'River house'], [$job->state, $job->name]);
        $draft->refresh();
        $this->assertSame(['INV-0002', 'paid', 30000], [$draft->reference, $draft->status, $draft->totals()['subtotal']]);
        $this->assertSame(1, $draft->payments()->count());
        $edited = TimesheetEntry::where('import_source', 'ts2')->sole();
        $this->assertSame(['1.50', $draft->id], [$edited->hours, $edited->invoice_id]);
        $this->assertNull(TimesheetEntry::where('import_source', $gone)->first());
        $this->assertSame('draft', TimesheetEntry::where('import_source', 'ts6')->sole()->week->status);

        // Paid time is left alone even if WorkflowMax changes it.
        TimesheetEntry::where('import_source', 'ts3')->update(['payroll_period_id' => \App\Models\PayrollPeriod::create(['start_date' => '2025-06-02', 'end_date' => '2025-06-08'])->id]);
        $data['timesheets'][2]['time'] = 300;
        $this->fakeApi($data);
        $this->download(true);
        $this->postJson(route('setup.workflowmax.preview'), ['staff' => ['s9' => 'skip']])->assertOk()
            ->assertJson(['counts' => ['jobs' => ['matched' => 1], 'invoices' => ['matched' => 2], 'time' => ['matched' => 4]]]);
    }
}
