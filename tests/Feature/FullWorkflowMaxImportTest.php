<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CustomFieldValue;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WorkflowMaxExport;
use Tests\TestCase;

class FullWorkflowMaxImportTest extends TestCase
{
    use RefreshDatabase, WorkflowMaxExport;

    public function test_the_full_export_is_imported_and_a_second_import_adds_nothing(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        $staff = User::factory()->create(['email' => 'sam@example.test']);
        $input = ['archive' => UploadedFile::fake()->createWithContent('export.zip', $this->export())];
        $json = ['Accept' => 'application/json'];

        $preview = $this->actingAs($admin)->post(route('setup.preview'), $input, $json)->assertOk();
        $preview->assertJson(['counts' => [
            'clients' => ['created' => 1], 'contacts' => ['created' => 1], 'client_addresses' => ['created' => 1],
            'jobs' => ['created' => 1], 'invoices' => ['created' => 3], 'payments' => ['created' => 3],
            'expenses' => ['created' => 2], 'time' => ['created' => 1], 'notes' => ['created' => 1], 'custom_values' => ['created' => 2],
        ]]);
        $this->assertStringContainsString('Unbilled credit', implode(' ', $preview->json('warnings')));
        $this->assertDatabaseCount('invoices', 0);

        $this->post(route('setup.import'), $input, $json)->assertOk();
        $client = Client::sole();
        $this->assertSame('accounts@client.test', $client->email);
        $this->assertSame('51824753556', $client->abn);
        $this->assertSame('Yes', $client->details['Zero-rated GST']);
        $this->assertSame('Pat Lee', $client->contacts()->sole()->name);
        $this->assertSame('1 Hay St, Perth WA 6000, Australia', $client->addresses()->sole()->formatted());

        $job = WorkJob::sole();
        $this->assertSame('Full fit-out', $job->description);
        $this->assertSame('PO-77', $job->client_order_number);
        $this->assertSame('Commercial', $job->category);
        $this->assertSame($staff->id, $job->manager_id);
        $this->assertEquals(5000, $job->budget_amount);
        $this->assertSame('Pat Lee', $job->contact->name);
        $this->assertTrue($job->staff->contains($staff));
        $this->assertSame('Stage A', CustomFieldValue::where('model_type', 'job')->sole()->value);
        $this->assertStringContainsString('Kick-off', $job->updates()->sole()->note);

        $paid = Invoice::where('reference', '2024-0001')->sole();
        $this->assertSame('paid', $paid->status);
        $this->assertSame(['subtotal' => 100000, 'gst' => 10001, 'total' => 110001], $paid->totals());
        $this->assertSame(0, $paid->balanceCents());
        $this->assertSame('-200.00', JobExpense::where('description', 'Credit applied')->sole()->billable_amount);
        $this->assertSame($paid->id, JobExpense::where('description', 'Credit applied')->sole()->invoice_id);
        $this->assertSame('submitted', JobExpense::where('description', 'Unbilled credit')->sole()->status);

        $unpaid = Invoice::where('reference', '2024-0002')->sole();
        $this->assertSame('approved', $unpaid->status);
        $this->assertSame(5500, $unpaid->balanceCents());
        $this->assertSame('void', Invoice::where('reference', '2024-0003')->sole()->status);
        $this->assertSame($staff->id, HistoricalTimeEntry::sole()->user_id);

        $this->get(route('clients.index'))->assertOk()->assertSee('Example client');
        $this->get(route('clients.index', ['search' => 'Pat']))->assertOk()->assertSee('Example client');
        $this->actingAs($staff)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($admin);
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Pat Lee')->assertSee('2024-0001');
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('PO-77')->assertSee('Stage A');
        $this->get(route('invoices.show', $paid))->assertOk()->assertSee('Payments')->assertSee('Tax invoice');
        $this->get(route('invoices.index', ['status' => 'approved']))->assertOk()->assertSee('2024-0002')->assertSee('$55.00');

        $job->update(['description' => 'Edited in WorkflowCraft']);
        $this->post(route('setup.preview'), $input, $json)->assertOk()
            ->assertJson(['counts' => ['invoices' => ['matched' => 3], 'jobs' => ['matched' => 1], 'time' => ['matched' => 1]]]);
        $this->post(route('setup.import'), $input, $json)->assertOk();
        $this->assertDatabaseCount('invoices', 3);
        $this->assertDatabaseCount('invoice_items', 5);
        $this->assertDatabaseCount('invoice_payments', 3);
        $this->assertDatabaseCount('job_expenses', 2);
        $this->assertDatabaseCount('historical_time_entries', 1);
        $this->assertDatabaseCount('client_contacts', 1);
        $this->assertSame('Edited in WorkflowCraft', $job->fresh()->description);
    }
}
