<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CustomField;
use App\Models\ExternalReference;
use App\Models\HistoricalTimeEntry;
use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\Organisation;
use App\Models\PayrollPeriod;
use App\Models\Task;
use App\Models\TimesheetWeek;
use App\Models\WorkJob;
use App\Services\Updates\Updater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Clears an organisation's work records so an export can be imported from scratch: clients, jobs,
 * tasks, timesheets, imported time, expenses, invoices, payments and custom fields. Accounts,
 * memberships, pay rates, leave, payroll periods, settings and document templates are kept.
 */
class OrganisationReset
{
    public function blocker(): ?string
    {
        return PayrollPeriod::whereNotNull('locked_at')->exists()
            ? 'This organisation has locked payroll periods, which were calculated from its timesheets. Reset is unavailable so that payroll history stays intact.'
            : null;
    }

    /** Back up an SQLite database before resetting. Returns the backup path, or null for other databases. */
    public function backup(): ?string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return null;
        }
        $folder = app(Updater::class)->backupRoot().'/'.gmdate('Ymd\THis\Z').'-before-reset';
        if (! is_dir($folder) && ! mkdir($folder, 0700, true)) {
            throw new RuntimeException('Could not create the backup folder.');
        }
        $target = $folder.'/database.sqlite';
        $pdo = DB::connection()->getPdo();
        $pdo->exec('VACUUM INTO '.$pdo->quote($target));
        if (! is_file($target) || ! filesize($target)) {
            throw new RuntimeException('The database backup is empty, so nothing was reset.');
        }

        return $folder;
    }

    /** @return array<string, int> how many records of each kind were removed */
    public function run(): array
    {
        if ($reason = $this->blocker()) {
            throw new RuntimeException($reason);
        }

        $receipts = [];
        $counts = DB::transaction(function () use (&$receipts) {
            Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
            $jobs = WorkJob::pluck('id');
            $invoices = Invoice::pluck('id');
            $weeks = TimesheetWeek::pluck('id');
            $receipts = JobExpense::whereNotNull('receipt_path')->pluck('receipt_path')->all();
            $counts = [
                'clients' => Client::count(), 'jobs' => $jobs->count(), 'tasks' => Task::count(), 'invoices' => $invoices->count(),
                'expenses' => JobExpense::count(), 'timesheet weeks' => $weeks->count(), 'imported time entries' => HistoricalTimeEntry::count(),
            ];

            // Children first, so every foreign key is satisfied as rows go.
            foreach ($invoices->chunk(500) as $ids) {
                DB::table('invoice_items')->whereIn('invoice_id', $ids)->delete();
                DB::table('invoice_payments')->whereIn('invoice_id', $ids)->delete();
            }
            foreach ($weeks->chunk(500) as $ids) {
                DB::table('timesheet_entries')->whereIn('timesheet_week_id', $ids)->delete();
            }
            JobExpense::query()->delete();
            Invoice::query()->delete();
            TimesheetWeek::query()->delete();
            HistoricalTimeEntry::query()->delete();
            foreach ($jobs->chunk(500) as $ids) {
                $tasks = DB::table('job_tasks')->whereIn('work_job_id', $ids)->pluck('id');
                foreach ($tasks->chunk(500) as $taskIds) {
                    DB::table('job_task_allocations')->whereIn('job_task_id', $taskIds)->delete();
                }
                DB::table('job_tasks')->whereIn('work_job_id', $ids)->delete();
                DB::table('job_staff')->whereIn('work_job_id', $ids)->delete();
                DB::table('job_status_updates')->whereIn('work_job_id', $ids)->delete();
            }
            DB::table('custom_field_values')->whereIn('custom_field_id', CustomField::pluck('id'))->delete();
            CustomField::query()->delete();
            WorkJob::query()->delete();
            foreach (Client::pluck('id')->chunk(500) as $ids) {
                DB::table('client_contacts')->whereIn('client_id', $ids)->delete();
                DB::table('client_addresses')->whereIn('client_id', $ids)->delete();
            }
            Client::query()->delete();
            Task::query()->delete();
            ExternalReference::query()->delete();
            Organisation::whereKey(Organisation::currentId())->update(['workflowmax_imported_at' => null]);

            return $counts;
        });

        // Files go only after the database change has committed.
        foreach ($receipts as $path) {
            Storage::disk('local')->delete($path);
        }

        return $counts;
    }
}
