<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Templates\InvoiceLayout;
use App\Services\Templates\InvoiceTemplateData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_fields_fill_lines_and_empty_lines_disappear(): void
    {
        $layout = new InvoiceLayout;
        $values = ['ClientName' => 'Harbour Co', 'ClientABN' => null, 'Address' => "PO Box 1\nPerth WA", 'Date' => new \DateTimeImmutable('2026-11-30')];

        $this->assertSame(['Harbour Co', 'PO Box 1', 'Perth WA', 'Due 30/11/2026', 'Plain text'],
            $layout->fillLines("{ClientName}\nABN: {ClientABN}\n{Address}\nDue {Date:d/m/Y}\nPlain text", $values));
        $this->assertSame('A &amp; B<br>30 November 2026', $layout->lines("A & B\n{Date}", $values));
        $this->assertSame([], $layout->fillLines('{Missing}', $values));
    }

    public function test_admins_design_preview_and_use_a_layout_for_invoice_pdfs(): void
    {
        Storage::fake('local');
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'manager']);
        $job = WorkJob::create(['client_id' => Client::create(['name' => 'Harbour Co'])->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $invoice = Invoice::create(['work_job_id' => $job->id, 'created_by' => $admin->id, 'request_key' => (string) Str::uuid(), 'number' => 1,
            'client_name' => 'Harbour Co', 'organisation_name' => 'Example studio', 'mode' => 'fixed', 'status' => 'approved',
            'invoice_date' => '2026-11-28', 'due_date' => '2026-12-12']);
        $invoice->items()->create(['kind' => 'task', 'description' => 'Stage 1', 'amount_cents' => 100000, 'gst_rate' => 10]);

        $this->actingAs($manager)->get(route('templates.layout.edit'))->assertForbidden();
        $this->actingAs($admin)->get(route('templates.layout.edit'))->assertOk()->assertSee('Letterhead invoice')->assertSee('{InvoiceNumber}');

        $layout = InvoiceLayout::defaults();
        $layout['page']['accent'] = '#AB1234';
        $layout['page']['font'] = 'Comic Sans';
        $layout['blocks'][] = ['type' => 'heading', 'text' => 'Custom heading {InvoiceNumber}', 'size' => 99, 'align' => 'sideways'];
        $layout['blocks'][] = ['type' => 'nonsense'];
        $this->post(route('templates.layout.update'), ['layout' => $layout])->assertRedirect(route('templates.layout.edit'));
        $saved = DocumentTemplate::where('kind', 'invoice')->sole()->layout;
        $this->assertSame('#AB1234', $saved['page']['accent']);
        $this->assertSame('DejaVu Sans', $saved['page']['font']);
        $this->assertEquals(['heading', 36, 'left'], [end($saved['blocks'])['type'], end($saved['blocks'])['size'], end($saved['blocks'])['align']]);

        $html = (new InvoiceLayout)->html($saved, (new InvoiceTemplateData)->build($invoice), null);
        $this->assertStringContainsString('Custom heading INV-000001', $html);
        $this->assertStringContainsString('$1,100.00', $html);
        // The preview pane gets a web page laid out as A4 sheets; the PDF is a separate download.
        $this->post(route('templates.layout.preview'), ['layout' => $layout, 'invoice' => $invoice->id])->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8')->assertSee('class="sheet"', false)->assertSee('Custom heading INV-000001')
            ->assertHeader('content-security-policy');
        $pdf = $this->post(route('templates.layout.preview'), ['layout' => $layout, 'invoice' => $invoice->id, 'format' => 'pdf'])->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->post(route('templates.layout.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 400, 120)])->assertRedirect();
        $this->assertNotNull(DocumentTemplate::where('kind', 'invoice')->sole()->logo_path);
        $this->post(route('templates.layout.preset'), ['preset' => 'simple'])->assertRedirect();
        $this->assertSame('#AB1234', DocumentTemplate::where('kind', 'invoice')->sole()->layout['page']['accent']);

        // The designed layout drives invoice PDFs only once it is chosen in Settings.
        $organisation = Organisation::find(1);
        $organisation->update(['settings' => ['invoice_pdf_layout' => 'designed']]);
        $pdf = $this->get(route('invoices.export', [$invoice, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('invoices.preview', $invoice))->assertOk()->assertSee('class="sheet"', false)->assertSee('$1,100.00');
    }

    public function test_only_the_main_organisations_admins_set_a_checked_libreoffice_path(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $settings = ['timezone' => 'Australia/Perth', 'invoice_pad' => 6, 'invoice_next' => 1, 'job_auto' => 0, 'job_pad' => 0, 'job_next' => 1,
            'payment_term_days' => 14, 'payment_term_rule' => 'after_invoice', 'timesheet_notes' => 'none', 'cost_markup' => 0, 'time_rounding' => 0,
            'time_format' => 'decimal', 'require_two_factor' => 0, 'invoice_pdf_layout' => 'designed'];

        $this->actingAs($admin)->put(route('settings.update'), $settings + ['soffice_path' => '/bin/sh'])->assertSessionHasErrors('soffice_path');
        $this->put(route('settings.update'), $settings + ['soffice_path' => '/tmp/not-there/soffice'])->assertSessionHasErrors('soffice_path');
        $this->assertNull(Organisation::installation()->fresh()->setting('soffice_path'));
        $this->put(route('settings.update'), $settings + ['soffice_path' => ''])->assertSessionHasNoErrors();
        $this->assertSame('designed', Organisation::find(1)->setting('invoice_pdf_layout'));
        $this->get(route('settings.edit'))->assertOk()->assertSee('LibreOffice program');

        // Another organisation's admin neither sees nor sets the installation's program.
        $this->post(route('organisations.create'), ['name' => 'Second workspace'])->assertRedirect();
        $this->get(route('settings.edit'))->assertOk()->assertDontSee('LibreOffice program');
        $this->put(route('settings.update'), $settings + ['soffice_path' => '/bin/sh'])->assertSessionHasNoErrors();
        $this->assertNull(Organisation::installation()->fresh()->setting('soffice_path'));

        if (is_executable('/usr/bin/soffice')) {
            $this->post(route('organisations.switch', 1));
            $this->put(route('settings.update'), $settings + ['soffice_path' => '/usr/bin/soffice'])->assertSessionHasNoErrors();
            $this->assertSame('/usr/bin/soffice', Organisation::installation()->fresh()->setting('soffice_path'));
        }
    }

    public function test_imported_invoices_list_the_imported_time_they_billed(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Alex Admin']);
        $client = \App\Models\Client::create(['name' => 'Harbour Co']);
        $job = \App\Models\WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $design = $job->jobTasks()->create(['task_id' => \App\Models\Task::create(['name' => 'Design'])->id]);
        $other = $job->jobTasks()->create(['task_id' => \App\Models\Task::create(['name' => 'Admin'])->id]);
        $make = fn (string $date, int $number) => \App\Models\Invoice::create(['work_job_id' => $job->id, 'created_by' => $admin->id,
            'request_key' => (string) \Illuminate\Support\Str::uuid(), 'reference' => 'WFM-'.$number, 'client_name' => 'Harbour Co',
            'organisation_name' => 'Example studio', 'mode' => 'actual', 'status' => 'approved', 'invoice_date' => $date, 'due_date' => $date]);
        $make('2026-09-30', 1);
        $invoice = $make('2026-10-31', 2);
        $invoice->items()->create(['kind' => 'task', 'job_task_id' => $design->id, 'minutes' => 180, 'unit_cents' => 20000, 'description' => 'Design', 'amount_cents' => 60000, 'gst_rate' => 10]);
        foreach ([['2026-09-29', $design, true, 'Billed last time'], ['2026-10-05', $design, true, 'Sketch options'], ['2026-10-20', $design, false, 'Not billable'],
            ['2026-10-21', $other, true, 'Other task'], ['2026-10-30', $design, true, 'Revisions'], ['2026-11-02', $design, true, 'After this invoice']] as $i => [$date, $task, $billable, $note]) {
            \App\Models\HistoricalTimeEntry::forceCreate(['organisation_id' => 1, 'user_id' => $admin->id, 'job_task_id' => $task->id, 'source_id' => 't'.$i,
                'entry_date' => $date, 'minutes' => 90, 'is_billable' => $billable, 'notes' => $note, 'created_at' => now()]);
        }

        $rows = (new InvoiceTemplateData)->build($invoice->fresh())['tables']['Time'];
        $this->assertSame(['Sketch options', 'Revisions'], array_column($rows, 'Note'));
        $this->assertSame('Alex Admin', $rows[0]['Name']);
        $this->assertSame('300.00', $rows[0]['Amount']);
        $html = (new InvoiceLayout)->html(InvoiceLayout::preset('letterhead') + InvoiceLayout::defaults(), (new InvoiceTemplateData)->build($invoice->fresh()), null, true);
        $this->assertStringContainsString('Schedule of professional time', $html);
        $this->assertSame(2, substr_count($html, 'class="sheet"'));
    }
}
