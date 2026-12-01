<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\Report;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Reports\ReportCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_reports_filter_group_total_and_export(): void
    {
        [$admin] = $this->data();
        $definition = [
            'name' => 'Outstanding by client', 'description' => 'Unpaid work', 'type' => 'invoices',
            'fields' => ['client', 'number', 'total', 'outstanding'],
            'criteria' => [['field' => 'outstanding', 'operator' => 'greater', 'value' => '0'], ['field' => '', 'operator' => 'equals', 'value' => '']],
            'match' => 'all', 'preset' => 'all', 'sort' => 'number', 'direction' => 'asc', 'group' => 'client', 'viewer_access' => 'none',
        ];

        $this->actingAs($admin)->get(route('reports.create', ['type' => 'invoices']))->assertOk()->assertSee('Amount outstanding (incl GST)');
        $this->post(route('reports.store'), array_replace($definition, ['fields' => ['nope']]))->assertSessionHasErrors('fields.0');
        $this->post(route('reports.store'), $definition)->assertRedirect();
        $report = Report::sole();
        $this->assertCount(1, $report->definition['criteria']);

        $page = $this->get(route('reports.show', $report))->assertOk();
        $page->assertSee('=Harbour Co')->assertSee('INV-000001')->assertSee('$1,100.00')->assertDontSee('INV-000002')->assertSee('Subtotal');
        $this->assertSame(1, $page->viewData('result')['count']);

        $csv = $this->get(route('reports.export', [$report, 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Harbour Co", $csv);
        $this->assertStringContainsString('1100.00', $csv);
        $this->put(route('templates.update', 'report'), ['title' => 'Operations & finance', 'footer' => 'Reference {reference}', 'colour' => '#125545'])->assertRedirect();
        $this->assertStringStartsWith('%PDF-', $this->get(route('reports.export', [$report, 'pdf']))->assertOk()->getContent());
        $word = $this->get(route('reports.export', [$report, 'docx']))->assertOk()->streamedContent();
        $temporary = tempnam(sys_get_temp_dir(), 'workflowcraft-report');
        try {
            file_put_contents($temporary, $word);
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($temporary));
            $xml = $archive->getFromName('word/document.xml');
            $archive->close();
            $this->assertStringContainsString('Operations &amp; finance', $xml);
            $this->assertStringContainsString('Reference outstanding-by-client', $xml);
        } finally {
            unlink($temporary);
        }
    }

    public function test_monthly_totals_any_conditions_and_date_presets(): void
    {
        [$admin] = $this->data();
        $this->actingAs($admin)->post(route('reports.store'), [
            'name' => 'By month', 'type' => 'invoices', 'fields' => ['date', 'number', 'subtotal'], 'criteria' => [
                ['field' => 'status', 'operator' => 'equals', 'value' => 'paid'], ['field' => 'number', 'operator' => 'contains', 'value' => '000001'],
            ], 'match' => 'any', 'preset' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31', 'direction' => 'asc', 'group' => 'month', 'viewer_access' => 'none',
        ])->assertRedirect();
        $result = $this->get(route('reports.show', Report::sole()))->assertOk()->assertSee('October 2026')->assertSee('November 2026')->viewData('result');
        $this->assertSame(2, $result['count']);
        $this->assertSame(150000.0, $result['totals']['subtotal']);
        $this->assertSame(1, $this->get(route('reports.show', [Report::sole(), 'preset' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']))->viewData('result')['count']);

        [$from, $to] = app(ReportCatalogue::class)->range('last_fy');
        $this->assertMatchesRegularExpression('/^\d{4}-07-01$/', $from);
        $this->assertMatchesRegularExpression('/^\d{4}-06-30$/', $to);
    }

    public function test_reports_are_shared_with_chosen_members_and_starters_cover_every_type(): void
    {
        [$admin, $staff, $other] = $this->data();
        $this->actingAs($admin)->post(route('reports.starters'))->assertRedirect();
        $this->assertSame(4, Report::count());
        $this->post(route('reports.starters'))->assertSessionHas('notice', 'The starter reports are already here.');
        foreach (Report::all() as $report) {
            $this->get(route('reports.show', $report))->assertOk();
        }
        foreach (array_keys(ReportCatalogue::TYPES) as $type) {
            $this->post(route('reports.store'), ['name' => "All {$type}", 'type' => $type, 'fields' => array_keys(app(ReportCatalogue::class)->fields($type)),
                'match' => 'all', 'preset' => 'all', 'direction' => 'desc', 'group' => 'none', 'viewer_access' => 'none'])->assertRedirect();
            $this->get(route('reports.show', Report::where('name', "All {$type}")->sole()))->assertOk();
        }

        $shared = Report::where('name', 'Time by staff this month')->sole();
        $shared->update(['viewer_ids' => [$staff->id], 'viewer_access' => 'none']);
        $this->actingAs($staff)->get(route('reports.index'))->assertOk()->assertSee('Time by staff this month')->assertDontSee('Active jobs');
        $this->get(route('dashboard'))->assertSee(route('reports.index'));
        $fixed = $this->get(route('reports.show', [$shared, 'preset' => 'all']))->assertOk()->assertDontSee('Date range');
        $this->assertSame('this_month', $fixed->viewData('dates')['preset']);
        $this->get(route('reports.edit', $shared))->assertForbidden();
        $this->actingAs($other)->get(route('reports.show', $shared))->assertForbidden();
        $this->get(route('reports.export', [$shared, 'csv']))->assertForbidden();

        $shared->update(['viewer_access' => 'dates']);
        $this->actingAs($staff)->get(route('reports.show', [$shared, 'preset' => 'all']))->assertOk()->assertSee('Date range');
    }

    private function data(): array
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['name' => 'Sam Staff']);
        $other = User::factory()->create(['name' => 'Other Staff']);
        $client = Client::create(['name' => '=Harbour Co']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $assignment = $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Design', 'default_billable_rate' => 180])->id, 'estimated_hours' => 10]);
        TimesheetWeek::create(['user_id' => $staff->id, 'week_start' => '2026-11-23', 'status' => 'approved'])->entries()->create(['job_task_id' => $assignment->id,
            'entry_date' => '2026-11-24', 'hours' => '2.00', 'is_billable' => true, 'pay_rate' => 50, 'billable_rate' => 180, 'multiplier' => 1, 'multiply_billable' => false]);
        foreach ([['2026-11-01', 'approved', 100000], ['2026-10-01', 'paid', 50000]] as $index => [$date, $status, $cents]) {
            $invoice = Invoice::create(['work_job_id' => $job->id, 'created_by' => $admin->id, 'request_key' => (string) Str::uuid(), 'number' => $index + 1,
                'client_name' => '=Harbour Co', 'organisation_name' => 'Example studio', 'mode' => 'fixed', 'status' => $status, 'invoice_date' => $date, 'due_date' => $date]);
            $invoice->items()->create(['kind' => 'task', 'description' => 'Stage', 'amount_cents' => $cents, 'gst_rate' => 10]);
            if ($status === 'paid') {
                $invoice->payments()->create(['paid_on' => $date, 'amount_cents' => 55000]);
            }
        }

        return [$admin, $staff, $other];
    }
}
