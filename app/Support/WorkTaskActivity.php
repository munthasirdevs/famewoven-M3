<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class WorkTaskActivity
{
    private const FIELDS = [
        'assignment_changed' => ['assignee_user_id' => 'Assignee'],
        'schedule_changed' => [
            'start_date' => 'Start date',
            'deadline_kind' => 'Deadline type',
            'due_on' => 'Date-only deadline',
            'due_at' => 'Timed deadline',
            'due_timezone' => 'Deadline timezone',
        ],
        'dependency_added' => ['prerequisite_id' => 'Prerequisite'],
        'dependency_removed' => ['prerequisite_id' => 'Prerequisite'],
        'visibility_added' => ['client_user_id' => 'Client'],
        'visibility_removed' => ['client_user_id' => 'Client'],
    ];

    public static function page(string $task): LengthAwarePaginator
    {
        return DB::table('work_task_activity')->where('task_id', $task)->whereIn('action', array_keys(self::FIELDS))
            ->orderByDesc('revision')->paginate(15, ['id', 'revision', 'actor_user_id', 'action', 'changes', 'created_at'], 'activity_page')
            ->through(function (stdClass $event): stdClass {
                $values = json_decode($event->changes, true, depth: 8);
                $event->changes = [];
                foreach (array_keys(self::FIELDS[$event->action] ?? []) as $field) {
                    $change = $values[$field] ?? null;
                    if (is_array($change) && array_key_exists('old', $change) && array_key_exists('new', $change)) {
                        $event->changes[$field] = ['old' => $change['old'], 'new' => $change['new']];
                    }
                }

                return $event;
            });
    }

    public static function referenceIds(LengthAwarePaginator $events, string $field): array
    {
        $ids = [];
        foreach ($events as $event) {
            foreach ($event->changes[$field] ?? [] as $value) {
                $id = self::referenceId($field, $value);
                if ($id !== null) {
                    $ids[$id] = $id;
                }
            }
        }

        return array_values($ids);
    }

    public static function present(stdClass $event, array $staff, array $prerequisites, array $clients): stdClass
    {
        $lookups = ['assignee_user_id' => $staff, 'prerequisite_id' => $prerequisites, 'client_user_id' => $clients];
        $details = [];
        foreach ($event->changes as $field => $change) {
            $names = $lookups[$field] ?? [];
            $details[] = [
                'label' => self::FIELDS[$event->action][$field],
                'old' => self::value($field, $change['old'], $names),
                'new' => self::value($field, $change['new'], $names),
            ];
        }

        return (object) [
            'id' => (int) $event->id,
            'revision' => (int) $event->revision,
            'action' => isset(self::FIELDS[$event->action]) ? $event->action : 'unknown',
            'created_at' => $event->created_at,
            'actor_name' => $staff[$event->actor_user_id] ?? null,
            'details' => $details,
        ];
    }

    private static function referenceId(string $field, mixed $value): string|int|null
    {
        if ($field === 'prerequisite_id') {
            return is_string($value) && Str::isUuid($value) ? strtolower($value) : null;
        }

        return (is_int($value) || is_string($value))
            ? (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null)
            : null;
    }

    private static function value(string $field, mixed $value, array $names): string
    {
        if ($value === null) {
            return $field === 'assignee_user_id' ? 'Unassigned' : 'None';
        }

        return match ($field) {
            'assignee_user_id' => $names[self::referenceId($field, $value)] ?? 'Former staff member',
            'prerequisite_id' => $names[self::referenceId($field, $value)] ?? 'Restricted prerequisite',
            'client_user_id' => $names[self::referenceId($field, $value)] ?? 'Client',
            'start_date', 'due_on' => self::date($value),
            'due_at' => self::timedDeadline($value),
            'deadline_kind' => match ($value) {
                'none' => 'None', 'date' => 'Date only', 'time' => 'Exact time', default => 'Unavailable',
            },
            'due_timezone' => $value === 'UTC' ? 'UTC' : 'Unavailable',
        };
    }

    private static function date(mixed $value): string
    {
        if (is_string($value) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $value;
        }

        return 'Unavailable';
    }

    private static function timedDeadline(mixed $value): string
    {
        if (is_string($value) && preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2}) (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/', $value, $parts) === 1
            && self::date($parts[1]) === $parts[1]) {
            return $value.' UTC';
        }

        return 'Unavailable';
    }
}
