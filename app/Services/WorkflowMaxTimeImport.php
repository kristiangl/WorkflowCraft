<?php

namespace App\Services;

use App\Models\ExternalReference;
use App\Models\HistoricalTimeEntry;
use App\Models\JobTask;
use App\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WorkflowMaxTimeImport
{
    private const COLUMNS = [
        'jobs' => ['Id', 'Job No'],
        'tasks' => ['Id', 'Name'],
        'job_tasks' => ['Id', 'Job Id', 'Task Id', 'Label'],
        'staff' => ['Id', 'Email'],
        'job_timesheets' => ['Id', 'Job No', 'Task Name', 'Staff', 'Date (DD/MM/YYYY)', 'Time (Duration)', 'Note', 'Billable'],
    ];

    public function __construct(private readonly WorkflowMaxImport $archive) {}

    public function prepare(string $path): array
    {
        [$tables] = $this->archive->readArchive($path, self::COLUMNS);
        $users = User::everInCurrentOrganisation()->get(['id', 'email'])->groupBy(fn (User $user) => mb_strtolower($user->email));
        // Staff chosen on the full import page are reused here.
        $chosen = ExternalReference::where('source', WorkflowMaxImport::SOURCE)->where('source_type', 'staff')
            ->whereIn('model_id', User::everInCurrentOrganisation()->pluck('id'))->pluck('model_id', 'source_id');
        $assignments = JobTask::whereHas('job')->whereHas('task')->with(['job', 'task'])->get()
            ->groupBy(fn (JobTask $assignment) => $this->key($assignment->job->job_number, $assignment->task->name, $assignment->label));
        $known = \App\Services\Timesheets\ImportedTimeCutover::knownSources();
        $rows = [];
        $counts = ['ready' => 0, 'already_imported' => 0, 'unmatched_staff' => 0, 'unmatched_task' => 0];

        foreach ($tables['job_timesheets'] as $sourceId => $row) {
            if ($known->has($sourceId)) {
                $counts['already_imported']++;
                continue;
            }

            $staff = $tables['staff'][$row['Staff']] ?? null;
            $matches = isset($chosen[$row['Staff']])
                ? collect([(object) ['id' => $chosen[$row['Staff']]]])
                : $users->get(mb_strtolower($staff['Email'] ?? ''));
            if ($matches?->count() !== 1) {
                $counts['unmatched_staff']++;
                continue;
            }

            // This export uses Job No for the job UUID and Task Name for the assignment UUID.
            $sourceJob = $tables['jobs'][$row['Job No']] ?? null;
            $sourceTask = $tables['job_tasks'][$row['Task Name']] ?? null;
            $catalogue = $tables['tasks'][$sourceTask['Task Id'] ?? ''] ?? null;
            if (! $sourceJob || ! $catalogue || $sourceTask['Job Id'] !== $sourceJob['Id']) {
                $counts['unmatched_task']++;
                continue;
            }

            $local = $assignments->get($this->key($sourceJob['Job No'], $catalogue['Name'], $sourceTask['Label']));
            if ($local?->count() !== 1) {
                $counts['unmatched_task']++;
                continue;
            }

            $rows[] = $this->row((string) $sourceId, $row, $matches->first()->id, $local->first()->id);
            $counts['ready']++;
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    public function store(string $path): array
    {
        return DB::transaction(function () use ($path) {
            Organisation::whereKey(Organisation::currentId())->lockForUpdate()->firstOrFail();
            $preview = $this->prepare($path);
            foreach (array_chunk($preview['rows'], 100) as $rows) {
                HistoricalTimeEntry::upsert($rows, ['organisation_id', 'source_id'], ['source_id']);
            }

            return $preview['counts'];
        }, 3);
    }

    private function key(string $number, string $task, ?string $label): string
    {
        return json_encode([$number, $task, (string) $label], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function row(string $sourceId, array $row, int $userId, int $assignmentId): array
    {
        $raw = $row['Date (DD/MM/YYYY)'];
        $format = str_contains($raw, '/') ? 'd/m/Y' : 'Y-m-d';
        try {
            $date = CarbonImmutable::createFromFormat('!'.$format, $raw);
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            throw new InvalidArgumentException('A historical time entry has an invalid date.');
        }
        $duration = $row['Time (Duration)'];
        $billable = match (strtolower($row['Billable'])) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => throw new InvalidArgumentException('A historical time entry has an invalid billable flag.'),
        };

        if (! $date || $date->format($format) !== $raw || ! preg_match('/^\d{1,4}$/D', $duration)
            || (int) $duration > 1440 || strlen($sourceId) > 100
            || ! mb_check_encoding($row['Note'], 'UTF-8')) {
            throw new InvalidArgumentException('The export contains an invalid historical date, duration, identifier or note.');
        }

        return [
            'organisation_id' => Organisation::currentId(),
            'source_id' => $sourceId,
            'user_id' => $userId,
            'job_task_id' => $assignmentId,
            'entry_date' => $date->toDateString(),
            'minutes' => (int) $duration,
            'is_billable' => $billable,
            'notes' => $row['Note'] === '' ? null : $row['Note'],
            'created_at' => now(),
        ];
    }
}
