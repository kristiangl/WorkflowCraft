<?php

namespace Tests\Feature;

use App\Models\HistoricalTimeEntry;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class HistoricalTimeImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_matched_time_is_imported_once_and_visible_to_its_owner(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email' => 'admin@example.test']);
        $staff = User::factory()->create(['is_active' => true, 'email' => 'staff@example.test']);
        Organisation::whereKey(1)->update(['name' => 'Example studio']);
        $archive = UploadedFile::fake()->createWithContent('migration.zip', $this->export());
        $input = ['archive' => $archive];
        $json = ['Accept' => 'application/json'];

        $this->actingAs($admin)->post(route('setup.time-preview'), $input, $json)->assertOk()->assertJson([
            'counts' => ['ready' => 0, 'unmatched_staff' => 1, 'unmatched_task' => 2],
        ]);
        // The full import brings in matched time along with the jobs it belongs to.
        $this->post(route('setup.preview'), $input, $json)->assertOk()->assertJson(['counts' => ['time' => ['created' => 1, 'skipped' => 2]]]);
        $this->assertDatabaseCount('historical_time_entries', 0);
        $this->post(route('setup.import'), $input, $json)->assertOk();
        $this->assertDatabaseCount('historical_time_entries', 1);
        $this->assertDatabaseCount('timesheet_entries', 0);
        $this->assertSame($staff->id, HistoricalTimeEntry::sole()->user_id);
        $this->post(route('setup.time-preview'), $input, $json)->assertOk()->assertJson([
            'counts' => ['ready' => 0, 'already_imported' => 1, 'unmatched_staff' => 1, 'unmatched_task' => 1], 'can_import' => false,
        ]);
        // Imported time sits on its owner's timesheet with their other time, read-only and counted in the day.
        $imported = HistoricalTimeEntry::sole();
        $week = ['week' => $imported->entry_date->toDateString()];
        $this->get(route('timesheets.index', $week))->assertOk()->assertDontSee('Example entry');
        $page = $this->actingAs($staff)->get(route('timesheets.index', $week))->assertOk()->assertSee('Example entry')->assertSee('1.50 h')
            ->assertDontSee('Imported')->assertDontSee('>Draft</span>', false);
        $this->assertStringContainsString('<strong>1.50</strong>', $page->getContent());
        $this->assertStringNotContainsString(route('timesheets.delete', $imported->id), $page->getContent());

        // It counts towards the 24-hour daily limit for new entries.
        $assignment = $imported->assignment;
        $assignment->job->update(['state' => 'active']);
        $assignment->update(['is_complete' => false]);
        $fields = ['job_id' => $assignment->work_job_id, 'job_task_id' => $assignment->id, 'entry_date' => $imported->entry_date->toDateString()];
        $this->post(route('timesheets.store'), $fields + ['hours' => '23'])->assertSessionHasErrors('hours');
        $this->post(route('timesheets.store'), $fields + ['hours' => '22.5'])->assertSessionHasNoErrors();
        \App\Models\TimesheetEntry::query()->delete();

        // A switch-over date after the entry leaves it as history.
        $this->actingAs($admin)->put(route('setup.cutover'), ['time_cutover' => '2026-01-04'])->assertSessionHas('notice', 'Switch-over date saved. 0 imported entries moved onto timesheets.');
        $this->assertDatabaseCount('historical_time_entries', 1);

        // On or before it, the entry becomes normal timesheet time that its owner can edit and submit.
        $this->put(route('setup.cutover'), ['time_cutover' => '2026-01-01'])->assertSessionHas('notice', 'Switch-over date saved. 1 imported entry moved onto timesheets.');
        $this->assertDatabaseCount('historical_time_entries', 0);
        $moved = \App\Models\TimesheetEntry::sole();
        $this->assertSame([$staff->id, '1.50', $imported->source_id, 'Example entry'], [$moved->week->user_id, $moved->hours, $moved->import_source, $moved->notes]);
        $this->actingAs($staff)->put(route('timesheets.update', $moved), $fields + ['hours' => '2', 'notes' => 'Corrected'])->assertSessionHasNoErrors();
        $this->assertSame('2.00', $moved->fresh()->hours);
        $this->post(route('timesheets.submit', $moved->week))->assertSessionHas('notice', 'Timesheet submitted for review.');

        // Importing the same export again doesn't bring the moved entry back.
        $this->actingAs($admin)->post(route('setup.time-preview'), $input, $json)->assertOk()->assertJson(['counts' => ['already_imported' => 1]]);
        $this->post(route('setup.preview'), $input, $json)->assertOk()->assertJson(['counts' => ['time' => ['matched' => 1]]]);
        $this->post(route('setup.import'), $input, $json)->assertOk();
        $this->assertDatabaseCount('historical_time_entries', 0);
        $this->assertDatabaseCount('timesheet_entries', 1);
    }

    private function export(): string
    {
        $files = [
            'clients' => "Id,Name\nc1,Example client\n",
            'jobs' => "Id,Name,Job No,Client,Status\nj1,Example job,J-101,c1,s1\nj2,Second job,J-102,c1,s1\n",
            'job_statuses' => "Id,Name\ns1,Completed\n",
            'tasks' => "Id,Name,Billable Rate\nt1,Drafting,120\n",
            'job_tasks' => "Id,Job Id,Task Id,Label,Custom Rate,Estimated Minutes,Billable,Completed\na1,j1,t1,Stage 1,,90,1,1\n",
            'staff' => "Id,Email\nu1,staff@example.test\nu2,missing@example.test\n",
            'job_timesheets' => "Id,Job No,Task Name,Staff,Date (DD/MM/YYYY),Time (Duration),Note,Billable\n"
                ."e1,j1,a1,u1,2026-01-03,=\"90\",Example entry,1\n"
                ."e2,j1,a1,u2,2026-01-03,90,Unknown staff,1\n"
                ."e3,j2,a1,u1,2026-01-03,90,Wrong job,1\n",
        ];
        $path = tempnam(sys_get_temp_dir(), 'workflowcraft-time-test-');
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
