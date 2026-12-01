<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Report;
use App\Models\User;
use App\Services\Reports\ReportCatalogue;
use App\Services\Reports\ReportRunner;
use App\Services\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /** Ready-made reports an admin can add with one click. */
    private const STARTERS = [
        ['name' => 'Outstanding invoices by job', 'description' => 'Unpaid invoices with what is still owed.', 'type' => 'invoices', 'definition' => [
            'fields' => ['job_number', 'job_name', 'client', 'number', 'due_date', 'total', 'paid', 'outstanding', 'days_overdue'],
            'criteria' => [['field' => 'outstanding', 'operator' => 'greater', 'value' => '0']], 'match' => 'all', 'preset' => 'all',
            'sort' => 'due_date', 'direction' => 'asc', 'group' => 'none']],
        ['name' => 'Time by staff this month', 'description' => 'Hours and charge-out for each person.', 'type' => 'time', 'definition' => [
            'fields' => ['staff', 'date', 'job_number', 'task', 'hours', 'billable_hours', 'charge', 'note'], 'criteria' => [], 'match' => 'all',
            'preset' => 'this_month', 'sort' => 'date', 'direction' => 'asc', 'group' => 'staff']],
        ['name' => 'Invoicing by month this financial year', 'description' => 'Invoiced, paid and outstanding totals per month.', 'type' => 'invoices', 'definition' => [
            'fields' => ['date', 'number', 'client', 'subtotal', 'gst', 'total', 'paid', 'outstanding'], 'criteria' => [['field' => 'status', 'operator' => 'not_equals', 'value' => 'Void']],
            'match' => 'all', 'preset' => 'this_fy', 'sort' => 'date', 'direction' => 'asc', 'group' => 'month']],
        ['name' => 'Active jobs', 'description' => 'Estimated against actual time, with invoicing to date.', 'type' => 'jobs', 'definition' => [
            'fields' => ['number', 'name', 'client', 'manager', 'estimated_hours', 'actual_hours', 'invoiced', 'outstanding'],
            'criteria' => [['field' => 'state', 'operator' => 'equals', 'value' => 'Active']], 'match' => 'all', 'preset' => 'all',
            'sort' => 'number', 'direction' => 'asc', 'group' => 'none']],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $reports = Report::orderBy('name')->get()->filter(fn (Report $report) => $report->visibleTo($user))->values();

        return view('reports.index', ['reports' => $reports, 'types' => ReportCatalogue::TYPES, 'admin' => $this->isAdmin($request)]);
    }

    public function create(Request $request, ReportCatalogue $catalogue)
    {
        $this->authorizeAdmin($request);
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(ReportCatalogue::TYPES))]])['type'] ?? 'invoices';
        $report = new Report(['type' => $type, 'definition' => ['fields' => array_slice(array_keys($catalogue->fields($type)), 0, 6),
            'criteria' => [], 'match' => 'all', 'preset' => 'all', 'direction' => 'asc', 'group' => 'none'], 'viewer_access' => 'none']);

        return $this->builder($report, $catalogue);
    }

    public function edit(Request $request, Report $report, ReportCatalogue $catalogue)
    {
        $this->authorizeAdmin($request);

        return $this->builder($report, $catalogue);
    }

    public function store(Request $request, ReportCatalogue $catalogue)
    {
        $this->authorizeAdmin($request);
        $report = Report::create($this->validated($request, $catalogue) + ['created_by' => $request->user()->id]);

        return redirect()->route('reports.show', $report)->with('notice', 'Report saved.');
    }

    public function update(Request $request, Report $report, ReportCatalogue $catalogue)
    {
        $this->authorizeAdmin($request);
        $report->update($this->validated($request, $catalogue));

        return redirect()->route('reports.show', $report)->with('notice', 'Report saved.');
    }

    public function destroy(Request $request, Report $report)
    {
        $this->authorizeAdmin($request);
        $report->delete();

        return redirect()->route('reports.index')->with('notice', 'Report deleted.');
    }

    public function starters(Request $request)
    {
        $this->authorizeAdmin($request);
        $added = 0;
        foreach (self::STARTERS as $starter) {
            if (! Report::where('name', $starter['name'])->exists()) {
                Report::create($starter + ['created_by' => $request->user()->id, 'viewer_ids' => [], 'viewer_access' => 'none']);
                $added++;
            }
        }

        return redirect()->route('reports.index')->with('notice', $added ? "{$added} starter reports added." : 'The starter reports are already here.');
    }

    public function show(Request $request, Report $report, ReportRunner $runner, ReportCatalogue $catalogue)
    {
        abort_unless($report->visibleTo($request->user()), 403);
        [$result, $dates] = $this->runReport($request, $report, $runner, $catalogue);

        return view('reports.show', ['report' => $report, 'result' => $result, 'dates' => $dates,
            'canChangeDates' => $this->canChangeDates($request, $report) && $catalogue->dateField($report->type) !== null,
            'presets' => ReportCatalogue::PRESETS, 'admin' => $this->isAdmin($request)]);
    }

    public function export(Request $request, Report $report, string $format, ReportRunner $runner, ReportCatalogue $catalogue, TableExport $export)
    {
        abort_unless($report->visibleTo($request->user()), 403);
        [$result] = $this->runReport($request, $report, $runner, $catalogue);
        $plain = $format === 'csv';
        $cell = fn ($value, $field) => self::cell($value, $field['type'], $plain);
        $rows = [];
        $line = fn (array $row) => array_map(fn ($key, $field) => $cell($row[$key] ?? null, $field), array_keys($result['columns']), $result['columns']);
        $subtotal = function (string $label, array $totals) use ($result, $cell) {
            $first = true;

            return array_map(function ($key, $field) use ($label, $totals, $cell, &$first) {
                if (array_key_exists($key, $totals)) {
                    return $cell($totals[$key], $field);
                }
                $value = $first ? $label : '';
                $first = false;

                return $value;
            }, array_keys($result['columns']), $result['columns']);
        };

        if ($result['group'] === 'month') {
            foreach ($result['groups'] as $group) {
                $rows[] = $subtotal($group['label'].' ('.$group['count'].')', $group['totals']);
            }
        } elseif ($result['groups']) {
            foreach ($result['groups'] as $group) {
                foreach ($group['rows'] as $row) {
                    $rows[] = $line($row);
                }
                $rows[] = $subtotal('Subtotal: '.$group['label'], $group['totals']);
            }
        } else {
            foreach ($result['rows'] as $row) {
                $rows[] = $line($row);
            }
        }
        if ($result['numeric']) {
            $rows[] = $subtotal('Total', $result['totals']);
        }
        $period = $result['from'] || $result['to']
            ? [($result['from'] ? CarbonImmutable::parse($result['from'])->format('j M Y') : 'Start').' – '.($result['to'] ? CarbonImmutable::parse($result['to'])->format('j M Y') : 'today')]
            : [];

        return $export->download($format, str($report->name)->slug()->value() ?: 'report', $report->name,
            array_column($result['columns'], 'label'), $rows, array_filter(array_merge($period, [$report->description])), 'report');
    }

    /** A value for display, or a plain one for spreadsheets. */
    public static function cell(mixed $value, string $type, bool $plain = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => $plain ? number_format($value / 100, 2, '.', '') : ($value < 0 ? '-' : '').'$'.number_format(abs($value) / 100, 2),
            'hours' => $plain ? number_format($value / 60, 2, '.', '') : Organisation::formatMinutes((int) round($value)),
            'date' => $plain ? (string) $value : CarbonImmutable::parse($value)->format('j M Y'),
            'bool' => $value ? 'Yes' : 'No',
            'number' => (string) (int) round($value),
            default => (string) $value,
        };
    }

    /** @return array{0: array, 1: array{preset: string, from: ?string, to: ?string}} */
    private function runReport(Request $request, Report $report, ReportRunner $runner, ReportCatalogue $catalogue): array
    {
        $definition = $report->definition;
        $dates = ['preset' => $definition['preset'] ?? 'all', 'from' => $definition['from'] ?? null, 'to' => $definition['to'] ?? null];
        if ($this->canChangeDates($request, $report) && $request->has('preset')) {
            $dates = $request->validate([
                'preset' => ['required', Rule::in(array_keys(ReportCatalogue::PRESETS))],
                'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            ]) + ['from' => null, 'to' => null];
        }

        return [$runner->run($report->type, $definition, $catalogue->range($dates['preset'], $dates['from'], $dates['to'])), $dates];
    }

    private function builder(Report $report, ReportCatalogue $catalogue)
    {
        $fields = collect($catalogue->fields($report->type))->map(fn ($field) => ['label' => $field['label'], 'type' => $field['type']])->all();

        return view('reports.builder', [
            'report' => $report, 'fields' => $fields, 'types' => ReportCatalogue::TYPES, 'operators' => ReportCatalogue::OPERATORS,
            'presets' => ReportCatalogue::PRESETS, 'hasDates' => $catalogue->dateField($report->type) !== null,
            'members' => User::inCurrentOrganisation()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request, ReportCatalogue $catalogue): array
    {
        $type = $request->validate(['type' => ['required', Rule::in(array_keys(ReportCatalogue::TYPES))]])['type'];
        // Blank condition rows are left over from the form; ignore them.
        $request->merge(['criteria' => array_values(array_filter((array) $request->input('criteria', []), fn ($rule) => is_array($rule) && ($rule['field'] ?? '') !== ''))]);
        $keys = array_keys($catalogue->fields($type));
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'fields' => 'required|array|min:1|max:40',
            'fields.*' => ['required', 'distinct', Rule::in($keys)],
            'criteria' => 'nullable|array|max:20',
            'criteria.*.field' => ['required', Rule::in($keys)],
            'criteria.*.operator' => ['required', Rule::in(array_keys(ReportCatalogue::OPERATORS))],
            'criteria.*.value' => 'nullable|string|max:255',
            'match' => 'required|in:all,any',
            'preset' => ['required', Rule::in(array_keys(ReportCatalogue::PRESETS))],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'sort' => ['nullable', Rule::in($keys)],
            'direction' => 'required|in:asc,desc',
            'group' => ['required', Rule::in(array_merge(['none', 'month'], $keys))],
            'viewer_ids' => 'nullable|array',
            'viewer_ids.*' => ['integer', Rule::in(User::inCurrentOrganisation()->pluck('id'))],
            'viewer_access' => 'required|in:none,dates',
        ]);

        return [
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'type' => $type,
            'definition' => [
                'fields' => array_values($data['fields']), 'criteria' => array_values($data['criteria'] ?? []), 'match' => $data['match'],
                'preset' => $data['preset'], 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null,
                'sort' => $data['sort'] ?? null, 'direction' => $data['direction'], 'group' => $data['group'],
            ],
            'viewer_ids' => array_map('intval', $data['viewer_ids'] ?? []), 'viewer_access' => $data['viewer_access'],
        ];
    }

    private function canChangeDates(Request $request, Report $report): bool
    {
        return $this->isAdmin($request) || $report->viewer_access === 'dates';
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()->organisationRole() === 'admin';
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($this->isAdmin($request), 403);
    }
}
