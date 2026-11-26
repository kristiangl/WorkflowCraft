<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\JobExpense;
use App\Models\TimesheetEntry;
use App\Models\WorkJob;
use App\Services\TableExport;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    private const FIELDS = [
        'jobs' => ['number' => 'Job number', 'job' => 'Job', 'client' => 'Client', 'status' => 'Status', 'budget' => 'Budget hours', 'used' => 'Hours used'],
        'time' => ['date' => 'Date', 'staff' => 'Staff', 'number' => 'Job number', 'task' => 'Task', 'status' => 'Week status', 'hours' => 'Hours', 'cost' => 'Labour cost', 'charge' => 'Charge-out'],
        'expenses' => ['date' => 'Date', 'number' => 'Job number', 'description' => 'Description', 'status' => 'Status', 'cost' => 'Cost', 'charge' => 'Charge-out'],
        'invoices' => ['date' => 'Date', 'number' => 'Invoice number', 'client' => 'Client', 'status' => 'Status', 'subtotal' => 'Subtotal', 'gst' => 'GST', 'total' => 'Total'],
    ];

    private const LABELS = ['jobs' => 'Jobs', 'time' => 'Timesheet entries', 'expenses' => 'Expenses', 'invoices' => 'Invoices'];

    private const NUMERIC = ['budget', 'used', 'hours', 'cost', 'charge', 'subtotal', 'gst', 'total'];

    public function index(Request $request, TableExport $export)
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(self::FIELDS))]])['type'] ?? 'jobs';
        $fields = self::FIELDS[$type];
        $input = $request->validate([
            'columns' => 'nullable|array|min:1',
            'columns.*' => ['required', 'distinct', Rule::in(array_keys($fields))],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
            'status' => 'nullable|string|max:30',
            'group' => ['nullable', Rule::in(array_keys($fields))],
            'format' => 'nullable|in:csv,pdf,docx',
            'preview' => 'nullable|boolean',
        ]);
        $columns = $input['columns'] ?? array_keys($fields);
        $headings = array_map(fn ($column) => $fields[$column], $columns);
        $group = $input['group'] ?? null;
        $rows = [];
        if ($request->boolean('preview') || isset($input['format'])) {
            $rows = $this->source($type, $input);
            if ($group) {
                $columns = [$group, ...array_filter($columns, fn ($column) => $column !== $group && in_array($column, self::NUMERIC, true))];
                $headings = array_map(fn ($column) => $fields[$column], $columns);
                $rows = $this->group($rows, $group, array_slice($columns, 1));
            }

            $rows = array_map(fn ($row) => array_map(fn ($field) => $row[$field], $columns), $rows);
            if (isset($input['format'])) {
                return $export->download($input['format'], 'workflowcraft-'.$type, self::LABELS[$type], $headings, $rows);
            }
        }

        return view('reports.index', compact('type', 'fields', 'columns', 'headings', 'rows') + [
            'types' => self::LABELS, 'rowCount' => count($rows),
        ]);
    }

    private function source(string $type, array $input): array
    {
        [$query, $date, $state] = match ($type) {
            'jobs' => [WorkJob::withBudgetHours()->with('client'), 'created_at', 'state'],
            'time' => [TimesheetEntry::whereHas('week')->whereHas('assignment.job')->whereHas('assignment.task')
                ->with(['week.user', 'assignment.job', 'assignment.task']), 'entry_date', null],
            'expenses' => [JobExpense::whereHas('job')->with('job'), 'expense_date', 'status'],
            'invoices' => [Invoice::with('items'), 'invoice_date', 'status'],
        };
        $query->when($input['from'] ?? null, fn ($builder, $from) => $builder->whereDate($date, '>=', $from))
            ->when($input['to'] ?? null, fn ($builder, $to) => $builder->whereDate($date, '<=', $to));
        if (isset($input['status'])) {
            if ($state !== null) {
                $query->where($state, $input['status']);
            } else {
                $query->whereHas('week', fn ($week) => $week->where('status', $input['status']));
            }
        }

        $records = $query->orderBy($date)->orderBy('id')->limit(5001)->get();
        if ($records->count() > 5000) {
            throw ValidationException::withMessages(['from' => 'Limit this report to 5,000 records using a narrower date range.']);
        }

        return $records->map(fn ($record) => match ($type) {
            'jobs' => ['number' => $record->job_number, 'job' => $record->name, 'client' => $record->client->name,
                'status' => $record->state, 'budget' => $record->budget_hours, 'used' => $record->budgetHoursUsed()],
            'time' => ['date' => $record->entry_date->toDateString(), 'staff' => $record->week->user->name,
                'number' => $record->assignment->job->job_number, 'task' => $record->assignment->task->name,
                'status' => $record->week->status, 'hours' => $record->hours, 'cost' => $record->labourCost(), 'charge' => $record->chargeOut()],
            'expenses' => ['date' => $record->expense_date->toDateString(), 'number' => $record->job->job_number,
                'description' => $record->description, 'status' => $record->status, 'cost' => $record->cost_amount, 'charge' => $record->billable_amount],
            'invoices' => ['date' => $record->invoice_date->toDateString(), 'number' => $record->number(), 'client' => $record->client_name,
                'status' => $record->status] + array_map(fn ($cents) => number_format($cents / 100, 2, '.', ''), $record->totals()),
        })->all();
    }

    private function group(array $rows, string $key, array $numeric): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $group = (string) ($row[$key] ?? '');
            $groups[$group][$key] = $group;
            foreach ($numeric as $column) {
                $groups[$group][$column] = (string) BigDecimal::of($groups[$group][$column] ?? 0)->plus($row[$column] ?? 0);
            }
        }

        return array_values($groups);
    }
}
