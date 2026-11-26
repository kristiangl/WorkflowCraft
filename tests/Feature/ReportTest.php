<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_grouped_reports_export_and_escape_spreadsheet_formulas(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $client = Client::create(['name' => '=Example client']);
        WorkJob::create(['client_id' => $client->id, 'job_number' => 'R-1', 'name' => 'Sample job', 'budget_hours' => 12.5]);
        $query = ['type' => 'jobs', 'columns' => ['client', 'budget'], 'group' => 'client'];

        $this->actingAs($admin)->get(route('templates.index'))->assertOk();
        $this->put(route('templates.update', 'report'), [
            'title' => 'Operations & finance', 'footer' => 'Reference {reference}', 'colour' => '#125545',
        ])->assertRedirect(route('templates.index'));
        $this->get(route('reports.index', $query + ['preview' => 1]))
            ->assertOk()->assertSee('12.5');
        $csv = $this->get(route('reports.index', $query + ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString("'=Example client", $csv->streamedContent());
        $pdf = $this->get(route('reports.index', $query + ['format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $word = $this->get(route('reports.index', $query + ['format' => 'docx']))->assertOk();
        $this->assertStringStartsWith("PK\x03\x04", $word->streamedContent());

        $temporary = tempnam(sys_get_temp_dir(), 'workflowcraft-report');
        try {
            file_put_contents($temporary, $word->streamedContent());
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($temporary));
            $xml = $archive->getFromName('word/document.xml');
            $archive->close();
            $this->assertStringContainsString('Operations &amp; finance', $xml);
            $this->assertStringContainsString('Reference workflowcraft-jobs', $xml);
            $this->assertStringContainsString('125545', $xml);
        } finally {
            unlink($temporary);
        }

        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->actingAs($staff)->get(route('reports.index', $query + ['format' => 'csv']))->assertForbidden();
    }
}
