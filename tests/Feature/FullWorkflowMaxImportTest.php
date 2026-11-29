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

    public function test_staff_can_be_matched_to_members_whose_emails_differ(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        // The owner signs in with a different email from the one WorkflowMax holds (sam@example.test).
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'owner@personal.test']);
        $other = User::factory()->create(['email' => 'other@example.test']);
        $input = ['archive' => UploadedFile::fake()->createWithContent('export.zip', $this->export())];
        $json = ['Accept' => 'application/json'];

        $this->actingAs($admin)->post(route('setup.preview'), $input, $json)->assertOk()
            ->assertJson(['staff' => [['source_id' => 'u1', 'email' => 'sam@example.test', 'entries' => 1, 'user_id' => null, 'how' => 'unmatched']],
                'counts' => ['time' => ['skipped' => 1]]])
            ->assertJsonFragment(['id' => $admin->id]);
        $this->post(route('setup.preview'), $input + ['staff' => ['u1' => 999999]], $json)->assertUnprocessable();
        $this->post(route('setup.preview'), $input + ['staff' => ['u1' => $admin->id]], $json)->assertOk()
            ->assertJson(['staff' => [['user_id' => $admin->id, 'how' => 'chosen']], 'counts' => ['time' => ['created' => 1]]]);

        $this->post(route('setup.import'), $input + ['staff' => ['u1' => $admin->id]], $json)->assertOk();
        $this->assertSame($admin->id, HistoricalTimeEntry::sole()->user_id);
        $this->assertSame($admin->id, WorkJob::sole()->manager_id);

        // The choice is remembered by later previews and by the separate time import.
        $this->post(route('setup.preview'), $input, $json)->assertOk()
            ->assertJson(['staff' => [['user_id' => $admin->id, 'how' => 'saved']], 'counts' => ['time' => ['matched' => 1]]]);
        HistoricalTimeEntry::query()->delete();
        $this->post(route('setup.time-preview'), $input, $json)->assertOk()->assertJson(['counts' => ['ready' => 1, 'unmatched_staff' => 0]]);

        // Choosing not to import someone forgets the saved choice.
        $this->post(route('setup.preview'), $input + ['staff' => ['u1' => '']], $json)->assertOk()
            ->assertJson(['staff' => [['user_id' => null, 'how' => 'skipped']], 'counts' => ['time' => ['skipped' => 1]]]);
        $this->post(route('setup.import'), $input + ['staff' => ['u1' => '']], $json)->assertOk();
        $this->post(route('setup.preview'), $input, $json)->assertOk()->assertJson(['staff' => [['how' => 'unmatched']]]);
    }

    public function test_staff_can_be_created_assigned_or_skipped_in_bulk(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'owner@personal.test']);
        $elsewhere = User::factory()->make(['email' => 'taken@example.test']);
        $elsewhere->save(); // An account in another organisation, not a member here.
        $staff = "Id,First Name,Last Name,Email,Base Rate,Is Currently Working,Deleted At\n"
            ."u1,Sam,Jones,sam@example.test,=\"45\",=\"1\",\n"
            ."u2,Former,Staffer,former@example.test,=\"30\",=\"0\",\n"
            ."u3,Taken,Email,taken@example.test,,=\"1\",\n"
            ."u4,No,Email,,,=\"1\",\n";
        $input = ['archive' => UploadedFile::fake()->createWithContent('export.zip', $this->export(['staff' => $staff]))];
        $json = ['Accept' => 'application/json'];
        $all = ['u1' => 'create', 'u2' => 'create', 'u3' => 'create', 'u4' => 'create'];

        $preview = $this->actingAs($admin)->post(route('setup.preview'), $input + ['staff' => $all], $json)->assertOk();
        $this->assertSame(['created' => 2, 'skipped' => 2], $preview->json('counts.staff'));
        $rows = collect($preview->json('staff'))->keyBy('source_id');
        $this->assertSame('create', $rows['u1']['action']);
        $this->assertFalse($rows['u2']['working']);
        $this->assertStringContainsString('another organisation', $rows['u3']['problem']);
        $this->assertStringContainsString('no valid email', $rows['u4']['problem']);
        $this->assertDatabaseMissing('users', ['email' => 'sam@example.test']);
        $this->post(route('setup.preview'), $input + ['staff' => ['u1' => 'everyone']], $json)->assertUnprocessable();

        $this->post(route('setup.import'), $input + ['staff' => $all], $json)->assertOk();
        $sam = User::whereEmail('sam@example.test')->sole();
        $membership = $sam->memberships()->sole();
        $this->assertSame(['staff', '45.00', null], [$membership->role, $membership->base_pay_rate, $membership->suspended_at]);
        $this->assertNotNull(User::whereEmail('former@example.test')->sole()->memberships()->sole()->suspended_at);
        $this->assertSame($sam->id, HistoricalTimeEntry::sole()->user_id);
        $this->assertSame(0, $elsewhere->memberships()->count());

        // A later import reuses the saved accounts without creating them again.
        $this->post(route('setup.preview'), $input, $json)->assertOk()->assertJson(['counts' => ['staff' => ['matched' => 2, 'skipped' => 2]]]);
        $this->assertSame(1, User::whereEmail('sam@example.test')->count());
    }
}
