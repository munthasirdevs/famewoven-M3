<?php

namespace App\Support;

use App\Services\ActivityLogger;
use App\Services\GeneralSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

final class WorkProjectLifecycle
{
    public const ACTIONS = ['archive', 'restore', 'pause', 'resume'];

    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public static function state(stdClass $project): string
    {
        return match (true) {
            $project->archived_at !== null => 'archived',
            $project->paused_at !== null => 'paused',
            default => 'active',
        };
    }

    public static function canArchive(string $project): bool
    {
        return ! DB::table('work_tasks')->where('project_id', $project)->whereNotIn('status', ['done', 'cancelled'])->exists();
    }

    /** Call while holding the workspace and project locks used by task writes. */
    public static function change(stdClass $project, string $action, int $revision, int $actor, string $reason): bool
    {
        abort_unless((int) $project->revision === $revision, 409, 'This project changed. Reload it before trying again.', self::HEADERS);
        $before = self::state($project);
        if (in_array([$action, $before], [['archive', 'archived'], ['restore', 'active'], ['restore', 'paused'], ['pause', 'paused'], ['resume', 'active']], true)) {
            return false;
        }

        abort_if($before === 'archived' && $action !== 'restore', 409, 'Restore this project before changing its availability.', self::HEADERS);
        abort_if($action === 'archive' && ! self::canArchive($project->id), 409, 'Finish or cancel active tasks before archiving this project.', self::HEADERS);
        abort_unless($revision < 4294967295, 409, 'This project cannot accept another revision.', self::HEADERS);

        $now = Date::now('UTC')->toImmutable();
        $at = $now->toDateTimeString();
        $fields = match ($action) {
            'archive' => ['archived_at' => $at],
            'restore' => ['archived_at' => null],
            'pause' => ['paused_at' => $at],
            'resume' => ['paused_at' => null],
        };
        $saved = DB::table('work_projects')->where('id', $project->id)->where('revision', $revision)
            ->update($fields + ['revision' => $revision + 1, 'updated_at' => $at]);
        abort_unless($saved === 1, 409, 'This project changed. Reload it before trying again.', self::HEADERS);
        $after = self::state((object) ($fields + (array) $project));
        if ($after === 'active') {
            WorkTaskRecurrences::skipMissed($project->id, $now);
        }
        DB::table('work_project_events')->insert([
            'project_id' => $project->id,
            'revision' => $revision + 1,
            'actor_user_id' => $actor,
            'action' => $action,
            'old_state' => $before,
            'new_state' => $after,
            'reason' => $reason,
            'created_at' => $at,
        ]);

        return true;
    }

    public static function retentionDays(int $workspaceId): int
    {
        if (Schema::hasTable('workspace_settings')) {
            $value = DB::table('workspace_settings')
                ->where('workspace_id', $workspaceId)
                ->where('setting_key', 'privacy_retention_work_archived_tasks_days')
                ->value('value');
            if (is_numeric($value) && (int) $value >= 30) {
                return (int) $value;
            }
        }

        return (int) (GeneralSettingsService::PRIVACY_CATEGORIES['work_archived_tasks']['default_days'] ?? 365);
    }

    /**
     * Permanently purge an archived project only after its approved retention window expires.
     * Call inside workspace + project locks.
     */
    public static function purge(stdClass $project, int $revision, int $actorId, string $reason, int $retentionDays): void
    {
        abort_unless((int) $project->revision === $revision, 409, 'This project changed. Reload it before trying again.', self::HEADERS);
        abort_if($project->archived_at === null, 409, 'Archive this project before requesting permanent deletion.', self::HEADERS);
        abort_if(! self::canArchive($project->id), 409, 'Active tasks remain; cannot permanently delete project.', self::HEADERS);

        $archivedAt = CarbonImmutable::parse((string) $project->archived_at, 'UTC');
        $eligibleAt = $archivedAt->addDays($retentionDays);
        abort_if(Date::now('UTC')->lt($eligibleAt), 409, "Retention policy requires {$retentionDays} days after archival (eligible {$eligibleAt->format('Y-m-d')} UTC).", self::HEADERS);

        $taskIds = DB::table('work_tasks')->where('project_id', $project->id)->pluck('id')->all();
        if ($taskIds !== []) {
            if (Schema::hasTable('work_task_comment_mentions')) {
                $commentIds = DB::table('work_task_comments')->whereIn('task_id', $taskIds)->pluck('id')->all();
                if ($commentIds !== []) {
                    DB::table('work_task_comment_mentions')->whereIn('comment_id', $commentIds)->delete();
                }
            }
            if (Schema::hasTable('work_task_recurrence_occurrences')) {
                $recurrenceIds = DB::table('work_task_recurrences')->whereIn('template_task_id', $taskIds)->pluck('id')->all();
                if ($recurrenceIds !== []) {
                    DB::table('work_task_recurrence_occurrences')->whereIn('recurrence_id', $recurrenceIds)->delete();
                }
                DB::table('work_task_recurrence_occurrences')->whereIn('task_id', $taskIds)->delete();
            }
            foreach ([
                'work_task_comments',
                'work_task_shares',
                'work_task_notices',
                'work_task_checklist_items',
                'work_task_activity',
                'work_task_transitions',
            ] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereIn('task_id', $taskIds)->delete();
                }
            }
            if (Schema::hasTable('work_task_recurrences')) {
                DB::table('work_task_recurrences')->whereIn('template_task_id', $taskIds)->delete();
            }
            if (Schema::hasTable('work_task_dependencies')) {
                DB::table('work_task_dependencies')
                    ->whereIn('task_id', $taskIds)
                    ->orWhereIn('prerequisite_task_id', $taskIds)
                    ->delete();
            }
            if (Schema::hasTable('work_task_subtasks')) {
                DB::table('work_task_subtasks')
                    ->whereIn('parent_task_id', $taskIds)
                    ->orWhereIn('child_task_id', $taskIds)
                    ->delete();
            }
            DB::table('work_tasks')->where('project_id', $project->id)->delete();
        }

        DB::table('work_project_events')->where('project_id', $project->id)->delete();
        DB::table('work_projects')->where('id', $project->id)->delete();

        ActivityLogger::log(
            'work.project.purged',
            "Permanently deleted expired archived project {$project->id} after {$retentionDays}-day retention.",
            [
                'project_id' => $project->id,
                'archived_at' => (string) $project->archived_at,
                'retention_days' => $retentionDays,
                'actor_user_id' => $actorId,
                'reason' => $reason,
            ]
        );
    }
}
