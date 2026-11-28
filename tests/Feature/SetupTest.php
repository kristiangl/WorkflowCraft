<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use App\Support\SetupCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_launch_creates_owner_and_admin_can_import_confirmed_export(): void
    {
        $this->get('/login')->assertRedirect(route('setup.start'));
        $this->get(route('setup.start'))->assertOk()->assertSee('Create your organisation')->assertSee(SetupCode::RELATIVE_PATH);
        $owner = ['name' => 'Alex Kelly', 'email' => 'alex@example.test',
            'password' => 'Example-pass-123', 'password_confirmation' => 'Example-pass-123'];
        $this->post(route('setup.create'), $owner + ['organisation' => 'Example Design', 'setup_code' => 'WRONG-CODE'])
            ->assertSessionHasErrors('setup_code');
        $this->assertDatabaseCount('users', 0);
        $code = strtolower(trim(file_get_contents(SetupCode::path())));
        $this->post(route('setup.create'), $owner + ['organisation' => 'Example Design', 'setup_code' => $code])
            ->assertRedirect(route('setup.team'));
        $this->assertFileDoesNotExist(SetupCode::path());
        $this->assertDatabaseHas('organisation_memberships', ['organisation_id' => 1, 'role' => 'admin']);
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => $owner['email'], 'role' => 'admin']);
        $this->assertSame('Example Design', Organisation::installation()->name);
        $this->get(route('setup.team'))->assertOk()->assertSee('Example Design');

        $staff = array_replace($owner, ['email' => 'staff@example.test']);
        $this->post(route('setup.users'), $staff + ['role' => 'staff'])->assertRedirect(route('setup.team'));
        $this->assertDatabaseHas('users', ['email' => $staff['email'], 'role' => 'staff']);
        $this->get(route('setup.import-page'))->assertOk()->assertSee('WorkflowMax by BlueRock');

        $archive = UploadedFile::fake()->createWithContent('example.zip', $this->export());
        $this->post(route('setup.import'), ['archive' => $archive], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post(route('setup.preview'), ['archive' => $archive], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['counts' => ['clients' => ['created' => 1], 'jobs' => ['created' => 1], 'tasks' => ['created' => 1], 'job_tasks' => ['created' => 1]], 'deferred' => 1, 'can_import' => true]);
        $this->assertDatabaseCount('work_jobs', 0);
        $this->post(route('setup.import'), ['archive' => $archive], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['redirect' => route('jobs.index')]);

        $job = WorkJob::firstOrFail();
        $this->assertSame('completed', $job->state);
        $assignment = $job->jobTasks()->firstOrFail();
        $this->assertSame('1.50', $assignment->estimated_hours);
        $this->assertSame('0.00', $assignment->effectiveBillableRate());
        $this->assertSame('120.00', $assignment->task->default_billable_rate);
        $this->assertTrue($assignment->is_complete);
        // Importing the same export again matches what is already here and creates nothing new.
        $job->update(['name' => 'Renamed after import']);
        $this->post(route('setup.preview'), ['archive' => $archive], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['counts' => ['jobs' => ['matched' => 1], 'job_tasks' => ['matched' => 1]], 'can_import' => true]);
        $this->post(route('setup.import'), ['archive' => $archive], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseCount('work_jobs', 1);
        $this->assertDatabaseCount('job_tasks', 1);
        $this->assertSame('Renamed after import', $job->fresh()->name);
        $this->actingAs(User::whereEmail($staff['email'])->firstOrFail())->get(route('setup.team'))->assertForbidden();
        $this->post(route('setup.preview'), ['archive' => $archive], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_production_setup_closes_after_creating_the_first_account(): void
    {
        config(['app.env' => 'production']);
        $this->get(route('setup.start'))->assertOk();
        $data = ['organisation' => 'Example Design', 'name' => 'Alex Kelly', 'email' => 'alex@example.test',
            'password' => 'Example-pass-123', 'password_confirmation' => 'Example-pass-123',
            'setup_code' => trim(file_get_contents(SetupCode::path()))];

        $this->post(route('setup.create'), $data)
            ->assertRedirect(route('setup.team'));
        $this->post(route('logout'));
        $this->get(route('setup.start'))->assertRedirect(route('login'));
        $this->post(route('setup.create'), $data)->assertNotFound();
    }

    protected function tearDown(): void
    {
        SetupCode::forget();
        parent::tearDown();
    }

    private function export(): string
    {
        $files = [
            'clients' => "Id,Name\nc1,Example client\n",
            'jobs' => "Id,Name,Job No,Client,Status\nj1,Example job,J-101,c1,s1\n",
            'job_statuses' => "Id,Name\ns1,Completed\n",
            'tasks' => "Id,Name,Billable Rate\nt1,Drafting,=\"120\"\n",
            'job_tasks' => "Id,Job Id,Task Id,Label,Custom Rate,Estimated Minutes,Billable,Completed\na1,j1,t1,Stage 1,125,90,0,1\n",
            'quotes' => "Id\nq1\n",
        ];
        $path = tempnam(sys_get_temp_dir(), 'workflowcraft-test-');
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
