<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\WorkJob;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ZipArchive;

class WorkflowMaxImport
{
    private const COLUMNS = [
        'clients' => ['Id', 'Name'],
        'job_statuses' => ['Id', 'Name'],
        'jobs' => ['Id', 'Name', 'Job No', 'Client', 'Status'],
        'tasks' => ['Id', 'Name', 'Billable Rate'],
        'job_tasks' => ['Id', 'Job Id', 'Task Id', 'Label', 'Custom Rate', 'Estimated Minutes', 'Billable', 'Completed'],
    ];

    public function read(string $path): array
    {
        [$tables, $deferred] = $this->readArchive($path, self::COLUMNS);

        return [$this->map($tables), $deferred];
    }

    public function readArchive(string $path, array $columns): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Choose a valid WorkflowMax ZIP export.');
        }

        $tables = [];
        $deferred = 0;
        try {
            if ($zip->numFiles > 200) {
                throw new InvalidArgumentException('The archive contains too many files.');
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $file = $zip->statIndex($index);
                $name = basename($file['name']);
                if (! str_ends_with($name, '.csv')) {
                    continue;
                }

                $table = substr($name, 0, -4);
                if (! isset($columns[$table])) {
                    $deferred++;
                    continue;
                }

                if (isset($tables[$table]) || $file['size'] > 5 * 1024 * 1024) {
                    throw new InvalidArgumentException("The archive contains a duplicate or oversized {$table}.csv.");
                }

                $stream = $zip->getStreamIndex($index);
                if (! is_resource($stream)) {
                    throw new InvalidArgumentException("Could not open {$table}.csv.");
                }

                try {
                    $tables[$table] = $this->readTable($table, $columns[$table], $stream);
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }

        $missing = array_diff_key($columns, $tables);
        if ($missing) {
            throw new InvalidArgumentException('Missing CSV files: '.implode(', ', array_keys($missing)).'.');
        }

        return [$tables, $deferred];
    }

    public function canImport(): bool
    {
        $organisation = Organisation::current();

        return $organisation->name !== null && $organisation->workflowmax_imported_at === null
            && ! Client::exists() && ! WorkJob::exists() && ! Task::exists();
    }

    public function store(array $data): void
    {
        DB::transaction(function () use ($data) {
            $claimed = Organisation::whereKey(Organisation::currentId())->whereNotNull('name')->whereNull('workflowmax_imported_at')
                ->update(['workflowmax_imported_at' => now()]);
            if (! $claimed || Client::exists() || WorkJob::exists() || Task::exists()) {
                throw new InvalidArgumentException('Import is available once, into an empty organisation.');
            }

            $clients = $tasks = $jobs = [];
            foreach ($data['clients'] as $id => $row) {
                $clients[$id] = Client::create($row)->id;
            }
            foreach ($data['tasks'] as $id => $row) {
                $tasks[$id] = Task::create($row)->id;
            }
            foreach ($data['jobs'] as $id => $row) {
                $row['client_id'] = $clients[$row['client_id']];
                $jobs[$id] = WorkJob::create($row);
            }
            foreach ($data['job_tasks'] as $row) {
                $job = $jobs[$row['job_id']];
                unset($row['job_id']);
                $row['task_id'] = $tasks[$row['task_id']];
                $job->jobTasks()->create($row);
            }
        });
    }

    private function readTable(string $table, array $columns, $stream): array
    {
        $header = fgetcsv($stream, escape: '');
        if (! $header) {
            throw new InvalidArgumentException("Missing headers in {$table}.csv.");
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        if (array_diff($columns, $header) || count($header) !== count(array_unique($header))) {
            throw new InvalidArgumentException("Unexpected headers in {$table}.csv.");
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $line++;
            if ($values === [null]) {
                continue;
            }
            if (count($values) !== count($header) || $line > 20001) {
                throw new InvalidArgumentException("Invalid or oversized {$table}.csv at record {$line}.");
            }

            $row = array_intersect_key(array_combine($header, $values), array_flip($columns));
            $row = array_map($this->value(...), $row);
            $id = $this->text($row['Id']);
            if (isset($rows[$id])) {
                throw new InvalidArgumentException("Duplicate IDs in {$table}.csv.");
            }
            $rows[$id] = $row;
        }

        return $rows;
    }

    private function map(array $tables): array
    {
        $clients = $tasks = $jobs = $assignments = [];
        foreach ($tables['clients'] as $id => $row) {
            $clients[$id] = ['name' => $this->text($row['Name'])];
        }
        foreach ($tables['tasks'] as $id => $row) {
            $tasks[$id] = ['name' => $this->text($row['Name']), 'default_billable_rate' => $this->number($row['Billable Rate']) ?? 0];
        }
        $states = ['active' => 'active', 'on hold' => 'on_hold', 'completed' => 'completed', 'cancelled' => 'cancelled'];
        foreach ($tables['jobs'] as $id => $row) {
            $status = strtolower($tables['job_statuses'][$row['Status']]['Name'] ?? '');
            if (! isset($clients[$row['Client']], $states[$status])) {
                throw new InvalidArgumentException('A job refers to a missing client or unsupported job status.');
            }

            $jobs[$id] = ['name' => $this->text($row['Name']), 'job_number' => $this->text($row['Job No'], 50),
                'client_id' => $row['Client'], 'state' => $states[$status]];
        }
        foreach ($tables['job_tasks'] as $row) {
            if (! isset($jobs[$row['Job Id']], $tasks[$row['Task Id']])) {
                throw new InvalidArgumentException('A job assignment refers to a missing job or task.');
            }

            $minutes = $this->number($row['Estimated Minutes']);
            $assignments[] = [
                'job_id' => $row['Job Id'], 'task_id' => $row['Task Id'],
                'label' => $row['Label'] === '' ? null : $this->text($row['Label']),
                'estimated_hours' => $minutes === null ? null : round($minutes / 60, 2),
                'override_billable_rate' => $this->number($row['Custom Rate']),
                'is_billable' => $this->flag($row['Billable']), 'is_complete' => $this->flag($row['Completed']),
            ];
        }

        foreach ([[$clients, 'name'], [$tasks, 'name'], [$jobs, 'job_number']] as [$rows, $column]) {
            $keys = array_map(mb_strtolower(...), array_column($rows, $column));
            if (count(array_unique($keys)) !== count($keys)) {
                throw new InvalidArgumentException('The export contains duplicate client names, task names or job numbers.');
            }
        }

        return ['clients' => $clients, 'jobs' => $jobs, 'tasks' => $tasks, 'job_tasks' => $assignments];
    }

    private function value(?string $value): string
    {
        $value = trim($value ?? '');

        // WorkflowMax wraps numbers in a literal Excel text formula. Unwrap the literal only.
        return preg_match('/^="([0-9.]+)"$/D', $value, $parts) ? $parts[1] : $value;
    }

    private function number(string $value): ?float
    {
        if ($value === '') {
            return null;
        }
        if (! preg_match('/^\d{1,8}(?:\.\d{1,6})?$/D', $value) || round((float) $value, 2) > 99999999.99) {
            throw new InvalidArgumentException('The export contains an invalid rate or time estimate.');
        }

        return (float) $value;
    }

    private function flag(string $value): bool
    {
        return match (strtolower($value)) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => throw new InvalidArgumentException('The export contains an invalid billable or completed flag.'),
        };
    }

    private function text(string $value, int $limit = 255): string
    {
        if ($value === '' || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit || str_contains($value, "\0")) {
            throw new InvalidArgumentException('The export contains a blank, invalid or oversized identifier or name.');
        }

        return $value;
    }
}
