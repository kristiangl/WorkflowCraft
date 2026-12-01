<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Runs a report definition: loads rows for the date range, applies the criteria, sorts, groups and totals.
 *
 * Definition keys: fields (ordered field keys), criteria (list of [field, operator, value]), match (all|any),
 * preset, from, to, sort, direction (asc|desc), group (none|month|a field key).
 */
class ReportRunner
{
    private const ROW_LIMIT = 20000;

    public function __construct(private ReportCatalogue $catalogue) {}

    /** @return array{columns: array<string, array>, rows: list<array>, groups: list<array>, totals: array, from: ?string, to: ?string, count: int} */
    public function run(string $type, array $definition, ?array $dates = null): array
    {
        $fields = $this->catalogue->fields($type);
        $chosen = array_values(array_filter($definition['fields'] ?? [], fn ($key) => isset($fields[$key]))) ?: array_slice(array_keys($fields), 0, 6);
        [$from, $to] = $dates ?? $this->catalogue->range($definition['preset'] ?? 'all', $definition['from'] ?? null, $definition['to'] ?? null);
        $dateField = $this->catalogue->dateField($type);
        if (! $dateField) {
            [$from, $to] = [null, null];
        }

        $source = $this->catalogue->rows($type, $from, $to);
        if ($source->count() > self::ROW_LIMIT) {
            throw ValidationException::withMessages(['from' => 'This report covers more than '.number_format(self::ROW_LIMIT).' records. Choose a shorter date range.']);
        }

        // Resolve every field used for display, criteria, sorting or grouping once per row.
        $criteria = array_values(array_filter($definition['criteria'] ?? [], fn ($rule) => isset($fields[$rule['field'] ?? ''], ReportCatalogue::OPERATORS[$rule['operator'] ?? ''])));
        $group = $definition['group'] ?? 'none';
        $sort = isset($fields[$definition['sort'] ?? '']) ? $definition['sort'] : ($dateField && isset($fields[$dateField]) ? $dateField : $chosen[0]);
        $needed = array_unique(array_merge($chosen, array_column($criteria, 'field'), [$sort], isset($fields[$group]) ? [$group] : [], $dateField && $group === 'month' ? [$dateField] : []));

        $rows = $source->map(function ($record) use ($fields, $needed) {
            $row = [];
            foreach ($needed as $key) {
                $row[$key] = ($fields[$key]['value'])($record);
            }

            return $row;
        })->filter(fn ($row) => $this->matches($row, $criteria, $fields, ($definition['match'] ?? 'all') === 'any'));

        $rows = $rows->sortBy(fn ($row) => $this->sortable($row[$sort] ?? null), SORT_REGULAR, ($definition['direction'] ?? 'asc') === 'desc')->values();
        $columns = array_intersect_key($fields, array_flip($chosen));
        $columns = array_replace(array_flip($chosen), $columns);
        $numeric = array_keys(array_filter($columns, fn ($field) => in_array($field['type'], ['money', 'hours', 'number'], true)));
        $sum = fn ($set) => array_combine($numeric, array_map(fn ($key) => $set->sum(fn ($row) => (float) ($row[$key] ?? 0)), $numeric)) ?: [];

        $groups = [];
        if ($group === 'month' && $dateField) {
            foreach ($rows->groupBy(fn ($row) => substr((string) ($row[$dateField] ?? ''), 0, 7) ?: 'No date') as $month => $set) {
                $groups[] = ['label' => $month === 'No date' ? $month : CarbonImmutable::parse($month.'-01')->format('F Y'), 'count' => $set->count(), 'totals' => $sum($set), 'rows' => []];
            }
        } elseif (isset($fields[$group])) {
            foreach ($rows->groupBy(fn ($row) => (string) ($row[$group] ?? '')) as $label => $set) {
                $groups[] = ['label' => $label === '' ? '(none)' : $label, 'count' => $set->count(), 'totals' => $sum($set), 'rows' => $set->all()];
            }
        }

        return ['columns' => $columns, 'rows' => $rows->all(), 'groups' => $groups, 'totals' => $sum($rows), 'from' => $from, 'to' => $to,
            'count' => $rows->count(), 'group' => $group, 'numeric' => $numeric];
    }

    private function matches(array $row, array $criteria, array $fields, bool $any): bool
    {
        if (! $criteria) {
            return true;
        }
        foreach ($criteria as $rule) {
            $result = $this->test($row[$rule['field']] ?? null, $rule['operator'], (string) ($rule['value'] ?? ''), $fields[$rule['field']]['type']);
            if ($any && $result) {
                return true;
            }
            if (! $any && ! $result) {
                return false;
            }
        }

        return ! $any;
    }

    private function test(mixed $value, string $operator, string $target, string $type): bool
    {
        $empty = $value === null || $value === '' || ($type === 'bool' && $value === false);
        if ($operator === 'empty' || $operator === 'not_empty') {
            return ($operator === 'empty') === $empty;
        }
        if (in_array($type, ['money', 'hours', 'number'], true)) {
            // People type dollars and hours; money is held in cents and hours in minutes.
            $left = (float) ($value ?? 0);
            $right = (float) str_replace([',', '$'], '', $target) * ($type === 'money' ? 100 : ($type === 'hours' ? 60 : 1));
        } elseif ($type === 'bool') {
            $left = $value ? 1 : 0;
            $right = in_array(strtolower($target), ['1', 'yes', 'true', 'y'], true) ? 1 : 0;
        } else {
            $left = mb_strtolower((string) ($value ?? ''));
            $right = mb_strtolower($type === 'date' && $target !== '' ? $this->date($target) : $target);
        }

        return match ($operator) {
            'equals' => $left == $right,
            'not_equals' => $left != $right,
            'contains' => str_contains((string) $left, (string) $right),
            'less' => $left < $right,
            'greater' => $left > $right,
            'less_or_equal' => $left <= $right,
            'greater_or_equal' => $left >= $right,
            default => true,
        };
    }

    private function date(string $value): string
    {
        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return $value;
        }
    }

    private function sortable(mixed $value): mixed
    {
        return is_string($value) ? mb_strtolower($value) : ($value ?? '');
    }
}
