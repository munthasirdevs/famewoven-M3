<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use stdClass;

final class WorkTaskNotices
{
    private const DELIVERABLE = ['pending', 'failed'];

    public const DEFAULT_PREFERENCES = ['assignment_enabled' => true, 'reminder_enabled' => true];

    public static function preferences(int $workspace, int $user): array
    {
        $saved = DB::table('work_task_notice_preferences')->where(['workspace_id' => $workspace, 'user_id' => $user])
            ->first(array_keys(self::DEFAULT_PREFERENCES));

        return $saved === null ? self::DEFAULT_PREFERENCES : array_map(fn ($enabled): bool => (bool) $enabled, (array) $saved);
    }

    /** Called in the workspace-locked transaction that saves the new assignment. */
    public static function recordAssignment(string $task, int $user, int $revision, int $workspace): void
    {
        $event = (string) $revision;
        self::pending($workspace)->where(['task_id' => $task, 'kind' => 'assignment'])
            ->where('event_key', '!=', $event)->update([
                'status' => 'suppressed', 'updated_at' => Date::now('UTC')->toDateTimeString(),
            ]);
        self::enqueue($workspace, $task, $user, 'assignment', $event);
    }

    public static function run(int $workspace): array
    {
        $clock = Date::now('UTC')->toImmutable();
        $asOf = $clock->toDateTimeString();
        $day = $clock->toDateString();
        $tomorrow = $clock->addDay()->toDateTimeString();
        self::tasks($workspace)->whereIn('work_tasks.status', array_keys(WorkTaskWorkflow::ACTIVE_STATES))
            ->whereNotNull('work_tasks.assignee_user_id')
            ->where(function (Builder $upcoming) use ($day, $asOf, $tomorrow): void {
                $upcoming->where(fn (Builder $date) => $date->where('work_tasks.deadline_kind', 'date')->where('work_tasks.due_on', $day))
                    ->orWhere(fn (Builder $time) => $time->where('work_tasks.deadline_kind', 'time')->whereBetween('work_tasks.due_at', [$asOf, $tomorrow]));
            })->select('work_tasks.id')->eachById(function (stdClass $candidate) use ($workspace, $day, $asOf, $tomorrow): void {
                DB::transaction(function () use ($workspace, $candidate, $day, $asOf, $tomorrow): void {
                    self::lockWorkspace($workspace);
                    $task = self::task($workspace, $candidate->id);
                    if ($task !== null && $task->assignee_user_id !== null && isset(WorkTaskWorkflow::ACTIVE_STATES[$task->status])) {
                        $event = self::reminderEvent($task, $day, $asOf, $tomorrow);
                        if ($event !== null) {
                            self::enqueue($workspace, $task->id, (int) $task->assignee_user_id, 'due_reminder', $event);
                        }
                    }
                }, attempts: 3);
            }, column: 'work_tasks.id', alias: 'id');

        $counts = ['delivered' => 0, 'suppressed' => 0, 'failed' => 0];
        self::pending($workspace)->select('id')->eachById(function (stdClass $notice) use ($workspace, $day, $asOf, $tomorrow, &$counts): void {
            $result = self::deliver($workspace, (int) $notice->id, $day, $asOf, $tomorrow);
            if ($result !== null) {
                $counts[$result]++;
            }
        });

        return $counts;
    }

    private static function deliver(int $workspace, int $id, string $day, string $asOf, string $tomorrow): ?string
    {
        try {
            return DB::transaction(function () use ($workspace, $id, $day, $asOf, $tomorrow): ?string {
                self::lockWorkspace($workspace);
                $notice = self::pending($workspace)->where('id', $id)->lockForUpdate()->first();
                if ($notice === null) {
                    return null;
                }

                $task = self::task($workspace, $notice->task_id);
                $user = User::query()->lockForUpdate()->find($notice->recipient_user_id);
                $enabled = self::preferences($workspace, (int) $notice->recipient_user_id);
                $eligible = $task !== null && (int) $task->assignee_user_id === (int) $notice->recipient_user_id
                    && isset(WorkTaskWorkflow::ACTIVE_STATES[$task->status]) && $user !== null && Gate::forUser($user)->allows('view-work');
                $consented = match ($notice->kind) {
                    'assignment' => $enabled['assignment_enabled'],
                    'due_reminder' => $task !== null && $enabled['reminder_enabled'] && $notice->event_key === self::reminderEvent($task, $day, $asOf, $tomorrow),
                    default => false,
                };
                $delivered = $eligible && $consented;
                $status = $delivered ? 'delivered' : 'suppressed';
                DB::table('work_task_notices')->where('id', $id)->update([
                    'status' => $status,
                    'delivered_at' => $delivered ? $asOf : null,
                    'attempts' => (int) $notice->attempts + (int) $delivered,
                    'failure_reason' => $delivered ? null : $notice->failure_reason,
                    'updated_at' => $asOf,
                ]);

                return $status;
            }, attempts: 3);
        } catch (QueryException $error) {
            self::recordFailure($workspace, $id, $asOf);
            Log::warning('Work notice delivery failed.', ['notice_id' => $id, 'failure_type' => $error::class]);

            return 'failed';
        }
    }

    private static function recordFailure(int $workspace, int $id, string $asOf): void
    {
        try {
            self::pending($workspace)->where('id', $id)->update([
                'status' => 'failed', 'attempts' => DB::raw('attempts + 1'), 'failure_reason' => 'In-app delivery failed.', 'updated_at' => $asOf,
            ]);
        } catch (QueryException $error) {
            Log::warning('Work notice failure could not be recorded.', ['notice_id' => $id, 'failure_type' => $error::class]);
        }
    }

    private static function reminderEvent(stdClass $task, string $day, string $asOf, string $tomorrow): ?string
    {
        return match ($task->deadline_kind) {
            'date' => $task->due_on === $day ? 'date:'.$task->due_on : null,
            'time' => $task->due_at >= $asOf && $task->due_at <= $tomorrow ? 'time:'.$task->due_at : null,
            default => null,
        };
    }

    private static function pending(int $workspace): Builder
    {
        return DB::table('work_task_notices')->where('workspace_id', $workspace)->whereIn('status', self::DELIVERABLE)->where('attempts', '<', 3);
    }

    private static function tasks(int $workspace): Builder
    {
        return DB::table('work_tasks')->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
            ->where('work_projects.workspace_id', $workspace);
    }

    private static function task(int $workspace, string $task): ?stdClass
    {
        return self::tasks($workspace)->where('work_tasks.id', $task)->lockForUpdate()->first([
            'work_tasks.id', 'work_tasks.assignee_user_id', 'work_tasks.status', 'work_tasks.deadline_kind', 'work_tasks.due_on', 'work_tasks.due_at',
        ]);
    }

    private static function lockWorkspace(int $workspace): void
    {
        DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first(['id']);
    }

    private static function enqueue(int $workspace, string $task, int $user, string $kind, string $event): void
    {
        $identity = ['task_id' => $task, 'recipient_user_id' => $user, 'kind' => $kind, 'event_key' => $event];
        $notices = DB::table('work_task_notices');
        if (! (clone $notices)->where($identity)->exists()) {
            $at = Date::now('UTC')->toDateTimeString();
            $notices->insert($identity + ['workspace_id' => $workspace, 'created_at' => $at, 'updated_at' => $at]);
        }
    }
}
