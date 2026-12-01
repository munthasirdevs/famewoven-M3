<?php

namespace App\Support;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
}
