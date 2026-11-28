<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\InvoiceDocument;
use App\Services\OrganisationReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Concerns\WorkflowMaxExport;
use Tests\TestCase;

class ClientsPaymentsAndResetTest extends TestCase
{
    use RefreshDatabase, WorkflowMaxExport;

    public function test_managers_create_and_edit_clients_contacts_and_addresses(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $staff = User::factory()->create();

        $this->actingAs($staff)->post(route('clients.store'), ['name' => 'Blocked'])->assertForbidden();
        $this->actingAs($manager)->post(route('clients.store'), ['name' => 'Harbour Co', 'abn' => '51 824 753 557'])->assertSessionHasErrors('abn');
        $this->post(route('clients.store'), ['name' => 'Harbour Co', 'email' => 'hello@harbour.test', 'abn' => '51 824 753 556'])->assertRedirect();
        $client = Client::sole();
        $this->assertSame('51824753556', $client->abn);
        $this->post(route('clients.store'), ['name' => 'harbour co'])->assertSessionHasErrors('name');

        $this->put(route('clients.update', $client), ['name' => 'Harbour Group', 'phone' => '08 9000 0000'])->assertRedirect();
        $this->assertSame('Harbour Group', $client->fresh()->name);

        $this->post(route('clients.contacts.store', $client), ['name' => 'Pat Lee', 'email' => 'pat@harbour.test'])->assertRedirect();
        $contact = $client->contacts()->sole();
        $this->put(route('clients.contacts.update', [$client, $contact]), ['name' => 'Pat Lee', 'position' => 'Director'])->assertRedirect();
        $this->assertSame('Director', $contact->fresh()->position);

        $this->post(route('clients.addresses.store', $client), ['type' => 'postal', 'line1' => 'PO Box 1', 'city' => 'Perth', 'state' => 'WA', 'postcode' => '6000'])->assertRedirect();
        $address = $client->addresses()->sole();
        $this->get(route('clients.show', $client))->assertOk()->assertSee('PO Box 1, Perth WA 6000')->assertSee('Director');

        $other = Client::create(['name' => 'Other client']);
        $this->delete(route('clients.contacts.delete', [$other, $contact]))->assertNotFound();
        $this->delete(route('clients.addresses.delete', [$client, $address]))->assertRedirect();
        $this->delete(route('clients.contacts.delete', [$client, $contact]))->assertRedirect();
        $this->assertSame(0, $client->contacts()->count() + $client->addresses()->count());
    }

    public function test_payments_settle_invoices_and_the_invoice_document_is_client_ready(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio', 'abn' => '51824753556', 'payment_instructions' => "BSB 000-000\nAccount 12345678"]);
        $manager = User::factory()->create(['role' => 'manager']);
        $client = Client::create(['name' => 'Harbour Co', 'abn' => '51824753556']);
        $client->addresses()->create(['type' => 'postal', 'line1' => 'PO Box 1', 'city' => 'Perth', 'state' => 'WA', 'postcode' => '6000']);
        $contact = $client->contacts()->create(['name' => 'Pat Lee']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'J-1', 'name' => 'Fit-out', 'billing_type' => 'fixed_fee',
            'contact_id' => $contact->id, 'client_order_number' => 'PO-77']);
        $this->actingAs($manager)->post(route('jobs.invoice.store', $job), ['invoice_date' => '2026-02-01', 'due_date' => '2026-02-15', 'gst_rate' => 10,
            'request_key' => (string) Str::uuid(), 'milestone' => 'Stage 1', 'amount' => '1000.00'])->assertRedirect();
        $invoice = Invoice::sole();

        $this->post(route('invoices.payments.store', $invoice), ['paid_on' => '2026-02-05', 'amount' => '100'])->assertConflict();
        $this->post(route('invoices.transition', $invoice), ['decision' => 'approved'])->assertRedirect();
        $this->post(route('invoices.payments.store', $invoice), ['paid_on' => '2026-02-05', 'amount' => '1100.01'])->assertSessionHasErrors('amount');
        $this->post(route('invoices.payments.store', $invoice), ['paid_on' => '2026-02-05', 'amount' => '400', 'reference' => 'EFT 1'])->assertRedirect();
        $this->assertSame(70000, $invoice->fresh()->load('items', 'payments')->balanceCents());
        $this->assertSame('approved', $invoice->fresh()->status);

        $data = app(InvoiceDocument::class)->data($invoice->fresh());
        $this->assertSame('Tax invoice', $data['title']);
        $this->assertSame(['Harbour Co', 'Attention: Pat Lee', 'PO Box 1, Perth WA 6000'], $data['billTo']);
        $this->assertSame('PO-77', $data['meta']['Your reference']);
        $this->assertSame(70000, $data['balance']);
        $html = view('exports.invoice', $data)->render();
        foreach (['ABN 51 824 753 556', 'Balance due', '$700.00', 'BSB 000-000', 'Please quote INV-000001'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->get(route('invoices.export', [$invoice, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('invoices.export', [$invoice, 'docx']))->assertOk();

        $this->post(route('invoices.payments.store', $invoice), ['paid_on' => '2026-02-10', 'amount' => '700'])->assertRedirect();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('2026-02-10', $invoice->fresh()->paid_at);
        $this->post(route('invoices.payments.store', $invoice), ['paid_on' => '2026-02-10', 'amount' => '1'])->assertConflict();
        $this->delete(route('invoices.payments.delete', [$invoice, $invoice->payments()->reorder()->latest('id')->first()]))->assertRedirect();
        $this->assertSame('approved', $invoice->fresh()->status);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Record a payment')->assertSee('EFT 1');
    }

    public function test_reset_clears_work_records_and_an_export_can_be_imported_again(): void
    {
        // Tests run inside a transaction, where SQLite cannot copy the database; the backup itself is checked separately.
        $this->partialMock(OrganisationReset::class, fn ($mock) => $mock->shouldReceive('backup')->andReturn('/backups/before-reset'));
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        $staff = User::factory()->create(['email' => 'sam@example.test', 'base_pay_rate' => 30]);
        $input = ['archive' => UploadedFile::fake()->createWithContent('export.zip', $this->export())];
        $json = ['Accept' => 'application/json'];
        $confirmed = ['auth.password_confirmed_at' => time()];

        $this->actingAs($admin)->withSession($confirmed)->post(route('setup.preview'), $input, $json)->assertOk();
        $this->post(route('setup.import'), $input, $json)->assertOk();
        $this->assertSame(3, Invoice::count());

        $this->post(route('setup.reset'), ['confirm' => 'Wrong name'])->assertSessionHasErrors('confirm');
        $this->assertSame(3, Invoice::count());
        $this->actingAs($staff)->post(route('setup.reset'), ['confirm' => 'Example studio'])->assertForbidden();

        $this->actingAs($admin)->get(route('setup.import-page'))->assertOk()->assertSee('Reset imported data');
        $this->post(route('setup.reset'), ['confirm' => 'Example studio'])->assertRedirect(route('setup.import-page'))->assertSessionHasNoErrors()
            ->assertSessionHas('notice', fn ($notice) => str_contains($notice, 'removed 1 clients') && str_contains($notice, '/backups/before-reset'));
        foreach (['clients', 'work_jobs', 'tasks', 'invoices', 'invoice_items', 'invoice_payments', 'job_expenses', 'historical_time_entries',
            'client_contacts', 'custom_fields', 'external_references', 'job_tasks', 'job_status_updates'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 2);
        $this->assertSame('30.00', $staff->memberships()->sole()->base_pay_rate);
        $this->assertNull(Organisation::current()->workflowmax_imported_at);

        $this->post(route('setup.preview'), $input, $json)->assertOk()->assertJson(['counts' => ['invoices' => ['created' => 3]]]);
        $this->post(route('setup.import'), $input, $json)->assertOk();
        $this->assertSame(3, Invoice::count());

        PayrollPeriod::create(['start_date' => '2020-01-01', 'end_date' => '2020-01-07'])->update(['locked_at' => now()]);
        $this->get(route('setup.import-page'))->assertSee('locked payroll periods');
        $this->post(route('setup.reset'), ['confirm' => 'Example studio'])->assertSessionHasErrors('confirm');
        $this->assertSame(3, Invoice::count());

    }
}
