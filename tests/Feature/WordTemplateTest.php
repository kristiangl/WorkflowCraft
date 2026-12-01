<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Templates\DocxMerge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class WordTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_word_templates_fill_fields_and_repeat_rows(): void
    {
        Storage::fake('local');
        Organisation::whereKey(1)->update(['name' => 'Example studio', 'payment_instructions' => "BSB 000-000\nAccount 12345678"]);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Alex Admin']);
        $manager = User::factory()->create(['role' => 'manager']);
        $invoice = $this->invoice($admin);

        $template = UploadedFile::fake()->createWithContent('invoice.docx', $this->docx());
        $this->actingAs($manager)->post(route('templates.word.upload'), ['template' => $template])->assertForbidden();
        $this->actingAs($admin)->post(route('templates.word.upload'), ['template' => UploadedFile::fake()->createWithContent('bad.docx', 'not a zip')])
            ->assertSessionHasErrors('template');
        $this->post(route('templates.word.upload'), ['template' => $template])->assertRedirect()
            ->assertSessionHas('notice', fn ($notice) => str_contains($notice, 'Task rows') && str_contains($notice, 'Not recognised, so they will print empty: Mystery'));
        $this->get(route('templates.index'))->assertOk()->assertSee('A Word template is in use')->assertSee('ClientCustom &lt;field name&gt;', false);

        $response = $this->get(route('invoices.export', [$invoice, 'docx']))->assertOk();
        $merged = tempnam(sys_get_temp_dir(), 'merged');
        file_put_contents($merged, $response->getContent());
        $text = $this->documentText($merged);
        unlink($merged);
        foreach (['Bill: Harbour Co', 'ABN: 51 824 753 556', 'Cut-off 27 Nov 2026', 'PO-77', 'Fee: 8% of works',
            'ROW Design – Stage 2 | 7.50 | 180.00 | 1,350.00', 'Due $1,350.00', 'BSB 000-000'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('TableStart', $text);
        $this->assertStringNotContainsString('Mystery', $text);

        if (app(\App\Services\Templates\WordToPdf::class)->binary()) {
            // Where LibreOffice is installed and the Word template is the chosen PDF layout, PDFs come from it too.
            $organisation = Organisation::find(1);
            $organisation->update(['settings' => array_replace($organisation->settings ?? [], ['invoice_pdf_layout' => 'word'])]);
            $pdf = $this->get(route('invoices.export', [$invoice, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }

        $this->delete(route('templates.word.remove'))->assertRedirect();
        $this->get(route('templates.word.download'))->assertNotFound();
    }

    public function test_regions_without_rows_disappear_and_paragraph_regions_repeat(): void
    {
        $folder = sys_get_temp_dir().'/workflowcraft-merge-'.bin2hex(random_bytes(4));
        mkdir($folder);
        file_put_contents($folder.'/in.docx', $this->docx('<w:p>'.$this->field('TableStart:Payment').$this->field('Date', '\\@ "dd/MM/yyyy"')
            .$this->text(' paid ').$this->field('Amount').$this->field('TableEnd:Payment').'</w:p>'));
        $unknown = (new DocxMerge)->render($folder.'/in.docx', ['ClientName' => 'X', 'Mystery' => null], [
            'Task' => [],
            'Payment' => [['Date' => new \DateTimeImmutable('2026-11-30'), 'Amount' => '10.00'], ['Date' => new \DateTimeImmutable('2026-12-01'), 'Amount' => '5.00']],
        ], $folder.'/out.docx');
        $text = $this->documentText($folder.'/out.docx');
        $this->assertStringContainsString('30/11/2026 paid 10.00', $text);
        $this->assertStringContainsString('01/12/2026 paid 5.00', $text);
        $this->assertStringNotContainsString('ROW', $text);
        $this->assertSame([], $unknown);
        array_map('unlink', glob($folder.'/*'));
        rmdir($folder);
    }

    private function invoice(User $admin): Invoice
    {
        $client = Client::create(['name' => 'Harbour Co', 'abn' => '51824753556']);
        $field = CustomField::create(['name' => 'Professional Fee', 'type' => 'Text Input', 'for_clients' => true]);
        CustomFieldValue::create(['custom_field_id' => $field->id, 'model_type' => 'client', 'model_id' => $client->id, 'value' => '8% of works']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out', 'client_order_number' => 'PO-77']);
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Design', 'default_billable_rate' => 180])->id, 'label' => 'Stage 2']);
        $week = TimesheetWeek::create(['user_id' => $admin->id, 'week_start' => '2026-11-23', 'status' => 'approved']);
        $invoice = Invoice::create(['work_job_id' => $job->id, 'created_by' => $admin->id, 'request_key' => (string) Str::uuid(), 'number' => 1,
            'client_name' => 'Harbour Co', 'organisation_name' => 'Example studio', 'mode' => 'actual', 'status' => 'approved',
            'invoice_date' => '2026-11-28', 'due_date' => '2026-12-12', 'cutoff_date' => '2026-11-27']);
        foreach (['3.50', '4.00'] as $hours) {
            $entry = $week->entries()->create(['job_task_id' => $assignment->id, 'entry_date' => '2026-11-24', 'hours' => $hours, 'is_billable' => true,
                'pay_rate' => 50, 'billable_rate' => 180, 'multiplier' => 1, 'multiply_billable' => false]);
            $invoice->items()->create(['kind' => 'time', 'job_task_id' => $assignment->id, 'minutes' => (int) ($hours * 60), 'unit_cents' => 18000,
                'timesheet_entry_id' => $entry->id, 'description' => 'Design', 'amount_cents' => (int) round($hours * 18000), 'gst_rate' => 0]);
        }

        return $invoice;
    }

    /** A Word document using both field forms Word writes, switches and a repeating table row. */
    private function docx(?string $body = null): string
    {
        $body ??= '<w:p>'.$this->text('Bill: ').$this->complex('ClientName').'</w:p>'
            .'<w:p>'.$this->field('ClientABN', '\\b "ABN: "').'</w:p>'
            .'<w:p>'.$this->text('Cut-off ').$this->complex('InvoiceCutoffDate', '\\@ "d MMM yyyy"').' '.$this->field('OrderNumber').'</w:p>'
            .'<w:p>'.$this->field('ClientCustom Professional Fee', '\\b "Fee: "').'</w:p>'
            .'<w:tbl><w:tr><w:tc><w:p>'.$this->field('TableStart:Task').$this->text('ROW ').$this->field('Description').'</w:p></w:tc>'
            .'<w:tc><w:p>'.$this->field('TimeDecimal').'</w:p></w:tc><w:tc><w:p>'.$this->field('Rate').'</w:p></w:tc>'
            .'<w:tc><w:p>'.$this->complex('Amount').$this->field('TableEnd:Task').'</w:p></w:tc></w:tr></w:tbl>'
            .'<w:p>'.$this->field('InvoiceAmountDue', '\\b $').$this->text(' ').$this->field('Mystery').'</w:p>'
            .'<w:p>'.$this->text('Due ').$this->field('InvoiceAmountDue', '\\b $').'</w:p>'
            .'<w:p>'.$this->field('PaymentAdviceText').'</w:p>';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            .' xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><w:body>'.$body.'</w:body></w:document>';
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    private function field(string $name, string $switches = ''): string
    {
        $instruction = htmlspecialchars(' MERGEFIELD '.(str_contains($name, ' ') ? '"'.$name.'"' : $name).' '.$switches.' \\* MERGEFORMAT ', ENT_XML1 | ENT_QUOTES);

        return '<w:fldSimple w:instr="'.$instruction.'"><w:r><w:t>«'.htmlspecialchars($name, ENT_XML1).'»</w:t></w:r></w:fldSimple>';
    }

    private function complex(string $name, string $switches = ''): string
    {
        return '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> MERGEFIELD '.$name.' '
            .htmlspecialchars($switches, ENT_XML1).' \\* MERGEFORMAT </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            .'<w:r><w:rPr><w:b/></w:rPr><w:t>«'.$name.'»</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
    }

    private function text(string $text): string
    {
        return '<w:r><w:t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r>';
    }

    /** The document's text, with table cells separated by " | " and paragraphs by new lines. */
    private function documentText(string $docx): string
    {
        $zip = new ZipArchive;
        $zip->open($docx);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $xml = str_replace(['</w:p></w:tc>', '</w:p>', '<w:br/>'], [' | ', "\n", "\n"], $xml);

        return html_entity_decode(strip_tags($xml));
    }
}
