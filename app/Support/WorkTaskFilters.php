<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WorkTaskFilters
{
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    private const DUE_DATE = "CASE work_tasks.deadline_kind WHEN 'date' THEN work_tasks.due_on WHEN 'time' THEN DATE(work_tasks.due_at) END";

    public static function normalize(array $input, array $statuses): array
    {
        $validated = Validator::make($input, [
            'view' => ['nullable', 'string', Rule::in(['list', 'board', 'calendar', 'mine'])],
            'project' => ['nullable', 'string', 'uuid'],
            'assignee' => ['nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== 'unassigned' && ((! is_int($value) && ! is_string($value))
                    || ! ctype_digit((string) $value) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)) {
                    $fail('Choose an assignee from the task list.');
                }
            }],
            'status' => ['nullable', 'string', Rule::in($statuses)],
            'priority' => ['nullable', 'string', Rule::in(array_keys(self::PRIORITIES))],
            'overdue' => ['nullable', Rule::in(['1'])],
            'due_from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'due_to' => ['nullable', 'string', 'date_format:Y-m-d', ...(isset($input['due_from']) ? ['after_or_equal:due_from'] : [])],
            'sort' => ['nullable', 'string', Rule::in(['created', 'due'])],
            'month' => ['exclude_unless:view,calendar', 'nullable', 'string', 'date_format:Y-m'],
        ])->validate();

        $filters = array_filter($validated, static fn ($value): bool => $value !== null && $value !== '');
        if (isset($filters['project'])) {
            $filters['project'] = strtolower($filters['project']);
        }

        return array_map(static fn ($value): string => (string) $value, $filters);
    }

    public static function apply(Builder $query, array $filters, string $asOf, array $activeStatuses): Builder
    {
        foreach (['project' => 'project_id', 'status' => 'status', 'priority' => 'priority'] as $field => $column) {
            if (isset($filters[$field])) {
                $query->where('work_tasks.'.$column, $filters[$field]);
            }
        }
        if (($filters['assignee'] ?? null) === 'unassigned') {
            $query->whereNull('work_tasks.assignee_user_id');
        } elseif (isset($filters['assignee'])) {
            $query->where('work_tasks.assignee_user_id', (int) $filters['assignee']);
        }
        if (isset($filters['overdue'])) {
            $query->whereIn('work_tasks.status', $activeStatuses)->where(function (Builder $late) use ($asOf): void {
                $late->where(fn (Builder $date) => $date->where('work_tasks.deadline_kind', 'date')
                    ->where('work_tasks.due_on', '<', substr($asOf, 0, 10)))
                    ->orWhere(fn (Builder $time) => $time->where('work_tasks.deadline_kind', 'time')->where('work_tasks.due_at', '<', $asOf));
            });
        }

        return self::withinDates($query, $filters['due_from'] ?? null, $filters['due_to'] ?? null);
    }

    public static function withinDates(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from === null && $to === null) {
            return $query;
        }

        return $query->where(function (Builder $deadlines) use ($from, $to): void {
            $deadlines->where(function (Builder $date) use ($from, $to): void {
                $date->where('work_tasks.deadline_kind', 'date');
                self::bounds($date, 'work_tasks.due_on', $from, $to);
            })->orWhere(function (Builder $time) use ($from, $to): void {
                $time->where('work_tasks.deadline_kind', 'time');
                self::bounds($time, 'work_tasks.due_at', $from === null ? null : $from.' 00:00:00', $to === null ? null : $to.' 23:59:59');
            });
        });
    }

    public static function order(Builder $query, string $sort): Builder
    {
        if ($sort === 'due') {
            $query->orderByRaw('CASE WHEN ('.self::DUE_DATE.') IS NULL THEN 1 ELSE 0 END')
                ->orderByRaw(self::DUE_DATE)
                ->orderByRaw("CASE WHEN work_tasks.deadline_kind = 'time' THEN 0 ELSE 1 END")
                ->orderBy('work_tasks.due_at');
        }

        return $query->orderByDesc('work_tasks.created_at')->orderByDesc('work_tasks.id');
    }

    private static function bounds(Builder $query, string $column, ?string $from, ?string $to): void
    {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }
        if ($to !== null) {
            $query->where($column, '<=', $to);
        }
    }
}
