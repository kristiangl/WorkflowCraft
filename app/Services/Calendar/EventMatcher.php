<?php

namespace App\Services\Calendar;

use App\Models\JobTask;
use Illuminate\Support\Collection;

/** Suggests the job, task, hours and notes for a calendar event from the job number in its title or description. */
class EventMatcher
{
    /** @var array<string, int> lower-case job number => job id */
    private array $numbers = [];

    /** @var Collection<int, Collection<int, JobTask>> open job tasks by job id */
    private Collection $tasks;

    /** @param Collection<int, JobTask> $assignments open job tasks with their jobs */
    public function __construct(Collection $assignments, private ?int $defaultTaskId)
    {
        $this->tasks = $assignments->groupBy('work_job_id');
        foreach ($assignments as $assignment) {
            $number = mb_strtolower(trim((string) $assignment->job->job_number));
            if ($number !== '') {
                $this->numbers[$number] = $assignment->work_job_id;
            }
        }
    }

    /** @return array{job: ?int, task: ?int, date: string, hours: string, notes: string} */
    public function suggest(array $event): array
    {
        $job = $this->findJob($event['title']) ?? $this->findJob($event['description']);
        $task = null;
        if ($job) {
            $open = $this->tasks[$job] ?? collect();
            $task = ($this->defaultTaskId ? $open->firstWhere('task_id', $this->defaultTaskId) : null)?->id
                ?? ($open->count() === 1 ? $open->first()->id : null);
        }
        $notes = trim($event['title'].($event['description'] !== '' ? "\n".$event['description'] : ''));

        return ['job' => $job, 'task' => $task, 'date' => $event['date'], 'hours' => number_format($event['minutes'] / 60, 2, '.', ''),
            'notes' => mb_substr($notes, 0, 2000)];
    }

    /** The first job number in the text, written on its own or followed by a separator, such as "367", "#367" or "WC-1042: design". */
    public function findJob(string $text): ?int
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\-\/._]*/u', mb_strtolower($text), $matches);
        foreach ($matches[0] as $token) {
            $candidate = rtrim($token, '-/._');
            while ($candidate !== '') {
                if (isset($this->numbers[$candidate])) {
                    return $this->numbers[$candidate];
                }
                // "367-stage2" or "367/02" still names job 367.
                $cut = max(strrpos($candidate, '-') ?: 0, strrpos($candidate, '/') ?: 0, strrpos($candidate, '_') ?: 0, strrpos($candidate, '.') ?: 0);
                $candidate = $cut > 0 ? rtrim(substr($candidate, 0, $cut), '-/._') : '';
            }
        }

        return null;
    }
}
