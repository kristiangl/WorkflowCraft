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
use Tests\TestCase;
use ZipArchive;

class FullWorkflowMaxImportTest extends TestCase
{
    use RefreshDatabase;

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

    private function export(): string
    {
        $files = [
            'clients' => "Id,Name,Email,Phone,ABN/WPN,Zero Rated GST,TFN\nc1,Example client,accounts@client.test,08 9000 0000,51 824 753 556,=\"1\",\n",
            'client_addresses' => "Id,Client Id,Type,Address/Mailing Line 1,Address/Mailing City,Address/Mailing State,Address/Mailing Postcode,Address/Mailing Country\n"
                ."ad1,c1,Physical,1 Hay St,Perth,WA,6000,Australia\n",
            'contacts' => "Id,First Name,Last Name,Name,Position,Email\nk1,Pat,Lee,Pat Lee,Director,pat@client.test\n",
            'client_contact' => "Client Id,Contact Id\nc1,k1\n",
            'staff' => "Id,First Name,Last Name,Email,Base Rate\nu1,Sam,Jones,sam@example.test,=\"45\"\n",
            'custom_fields' => "Id,Name,Dropdown List Options,Type,Usage - Client,Usage - Job\nf1,Stage,,Text Input,=\"1\",=\"1\"\n",
            'client_custom_field_values' => "Custom Field Id,Client ID,Value\nf1,c1,Client stage\n",
            'job_custom_field_values' => "Custom Field Id,Job ID,Value\nf1,j1,Stage A\nf1,j1,\n",
            'job_categories' => "Id,Name\ncat1,Commercial\n",
            'job_statuses' => "Id,Name\ns1,In Progress\n",
            'jobs' => "Id,Name,Job No,Client Manager,Job Manager,Client,Contact,Category,Status,Client Order Number,Description,Budget,Start Date (DD/MM/YYYY),Due Date (DD/MM/YYYY),Completed Date (DD/MM/YYYY)\n"
                ."j1,Fit-out,J-100,u1,u1,c1,k1,cat1,s1,PO-77,Full fit-out,=\"5000.0000\",2024-01-01,2024-06-30,\n",
            'job_phases' => "Id,Job Id,Name,Description\np1,j1,Design,Concept work\n",
            'tasks' => "Id,Name,Base Rate,Billable Rate\nt1,Drafting,=\"40\",=\"150\"\n",
            'job_tasks' => "Id,Job Id,Task Id,Label,Custom Rate,Estimated Minutes,Billable,Completed\na1,j1,t1,,,=\"600\",=\"1\",=\"0\"\n",
            'job_staff' => "Organization User Id,Job Id,Custom Rate\nu1,j1,\n",
            'job_task_staff' => "Organization User Id,Job Task Id,Allocated Minutes\nu1,a1,=\"300\"\n",
            'job_notes' => "Job Id,Job Task Id,Job Folder Id,Organization User Id,Title,Note,Created At\nj1,,,,Kick-off,Met the client,2024-01-02 09:00:00\n",
            'job_costs' => "Description,Notes,Date,Unit Cost,Unit Price,Billable,Quantity,Job Id\n"
                ."Credit applied,,2024-02-01,=\"0\",=\"200\",=\"1\",=\"-1\",j1\n"
                ."Unbilled credit,,2024-02-02,=\"0\",=\"300\",=\"1\",=\"-1\",j1\n",
            'invoices' => "Id,Client Id,Contact Id,Invoice Number,Invoice Description,Invoice Date,Invoice Due Date,Is Cancelled,Invoice Type Name,Invoice Mode,Approved Amount,Approved Amount Tax\n"
                ."i1,c1,k1,2024-0001,Stage 1,2024-02-01,2024-02-15,=\"0\",Progress Invoice,Actual,=\"1000\",=\"100.01\"\n"
                ."i2,c1,k1,2024-0002,Stage 2,2024-03-01,2024-03-15,=\"0\",Progress Invoice,Actual,=\"100\",=\"10\"\n"
                ."i3,c1,k1,2024-0003,Cancelled,2024-03-02,2024-03-16,=\"1\",Progress Invoice (Cancelled),Actual,=\"50\",=\"5\"\n",
            'invoice_job' => "Invoice Id,Job Id\ni1,j1\ni2,j1\ni3,j1\n",
            'invoice_task' => "Task Id,Invoice Id,Invoice Task Description,Time,Billable Rate,Final Amount,Tax Rate1,Label,Job Id,Job Task Id\n"
                ."t1,i1,,=\"480\",=\"150\",=\"1200\",=\"10\",,j1,a1\n"
                ."t1,i2,,=\"40\",=\"150\",=\"100\",=\"10\",,j1,a1\n"
                ."t1,i3,,=\"20\",=\"150\",=\"50\",=\"10\",,j1,a1\n",
            'invoice_costs' => "Invoice ID,Invoice Cost Description,Invoice Cost Notes,Quantity,Unit Price,Final Amount,Tax Rate1,Job ID\n"
                ."i1,Credit applied,,=\"-1\",=\"200\",=\"-200\",=\"10\",j1\n"
                ."i1,Printing,,=\"1\",=\"0\",=\"0\",=\"0\",j1\n",
            'payments' => "Invoice ID,Date,Amount,Reference\ni1,2024-02-10,=\"600\",Bank\ni1,2024-02-20,=\"500.01\",Bank\ni2,2024-03-05,=\"55\",Part\n",
            'job_timesheets' => "Id,Job No,Task Name,Staff,Date (DD/MM/YYYY),Time (Duration),Note,Billable\ne1,j1,a1,u1,2024-01-03,=\"60\",Drafting,=\"1\"\n",
            'lead_stages' => "Id,Name\nl1,Lead\n",
        ];
        $path = tempnam(sys_get_temp_dir(), 'workflowcraft-full-import-');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $archive->addFromString($name.'.csv', $contents);
        }
        $archive->close();

        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}
