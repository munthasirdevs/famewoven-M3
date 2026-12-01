<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final class WorkTaskWorkflow
{
    public const STARTER_STATES = ['backlog' => 'Backlog', 'todo' => 'To do', 'in_progress' => 'In progress'];

    public const ACTIVE_STATES = self::STARTER_STATES + ['blocked' => 'Blocked', 'in_review' => 'In review'];

    public const STATUSES = self::ACTIVE_STATES + ['done' => 'Done', 'cancelled' => 'Cancelled'];

    public const ACTIONS = [
        'start' => ['label' => 'Start work', 'from' => ['backlog', 'todo'], 'to' => 'in_progress', 'actor' => 'contributor'],
        'submit_review' => ['label' => 'Submit for review', 'from' => ['in_progress'], 'to' => 'in_review', 'actor' => 'contributor', 'review_required' => true],
        'approve_review' => ['label' => 'Approve and complete', 'from' => ['in_review'], 'to' => 'done', 'actor' => 'reviewer', 'review_required' => true],
        'request_changes' => ['label' => 'Request changes', 'from' => ['in_review'], 'to' => 'in_progress', 'actor' => 'reviewer', 'review_required' => true, 'requires_reason' => true],
        'complete' => ['label' => 'Complete task', 'from' => ['in_progress'], 'to' => 'done', 'actor' => 'contributor', 'review_required' => false],
        'block' => ['label' => 'Block task', 'from' => ['backlog', 'todo', 'in_progress'], 'to' => 'blocked', 'actor' => 'manager', 'requires_reason' => true, 'requires_blocker' => true],
        'unblock' => ['label' => 'Resolve blocker', 'from' => ['blocked'], 'to' => 'in_progress', 'actor' => 'manager', 'requires_reason' => true],
        'cancel' => ['label' => 'Cancel task', 'from' => ['backlog', 'todo', 'in_progress'], 'to' => 'cancelled', 'actor' => 'manager', 'requires_reason' => true],
        'reopen' => ['label' => 'Reopen task', 'from' => ['done', 'cancelled'], 'to' => 'in_progress', 'actor' => 'manager', 'requires_reason' => true],
    ];

    public static function availableActions(stdClass $task, User $actor, bool $manager, bool $reviewOverride): array
    {
        $available = [];
        foreach (self::ACTIONS as $key => $action) {
            if (self::allowsState($task, $action) && self::allowsActor($task, $actor, $action, $manager, $reviewOverride)) {
                $available[$key] = [
                    'label' => $action['label'],
                    'requires_reason' => $action['requires_reason'] ?? false,
                    'requires_blocker' => $action['requires_blocker'] ?? false,
                ];
            }
        }

        return $available;
    }

    public static function allowsState(stdClass $task, array $action): bool
    {
        return in_array($task->status, $action['from'], true)
            && (! array_key_exists('review_required', $action) || (bool) $task->review_required === $action['review_required']);
    }

    public static function allowsActor(stdClass $task, User $actor, array $action, bool $manager, bool $reviewOverride): bool
    {
        $actorId = (int) $actor->getKey();

        return match ($action['actor']) {
            'contributor' => $manager || (int) $task->assignee_user_id === $actorId,
            'reviewer' => $reviewOverride || (int) $task->reviewer_user_id === $actorId,
            'manager' => $manager,
        };
    }

    /** Read inside the workspace-locked transaction shared by status and relationship changes. */
    public static function completionProblem(stdClass $task, int $workspace): ?string
    {
        if ($task->block_reason !== null || $task->blocker_user_id !== null) {
            return 'Resolve the task blocker before completing this work.';
        }

        $children = DB::table('work_task_subtasks as links')
            ->leftJoin('work_tasks as children', 'children.id', '=', 'links.child_task_id')
            ->where('links.parent_task_id', $task->id)->where('links.is_required', true)
            ->lockForUpdate()->get(['children.project_id', 'children.status']);
        if ($children->contains(fn (stdClass $child): bool => $child->project_id !== $task->project_id || $child->status !== 'done')) {
            return 'Finish the required subtasks before completing this work.';
        }

        $prerequisites = DB::table('work_task_dependencies as links')
            ->leftJoin('work_tasks as prerequisites', 'prerequisites.id', '=', 'links.prerequisite_task_id')
            ->leftJoin('work_projects as projects', 'projects.id', '=', 'prerequisites.project_id')
            ->where('links.task_id', $task->id)->lockForUpdate()->get(['projects.workspace_id', 'prerequisites.status']);
        if ($prerequisites->contains(fn (stdClass $prerequisite): bool => (int) $prerequisite->workspace_id !== $workspace || $prerequisite->status !== 'done')) {
            return 'Finish the task prerequisites before completing this work.';
        }

        return null;
    }

    /** Persist the change and its history in the caller's transaction. */
    public static function record(stdClass $task, User $actor, string $action, string $status, ?string $reason = null, array $fields = []): bool
    {
        $revision = (int) $task->revision;
        if ($revision >= 4294967295) {
            return false;
        }

        $at = Date::now('UTC')->toDateTimeString();
        $changed = DB::table('work_tasks')->where('project_id', $task->project_id)->where('id', $task->id)
            ->where('revision', $revision)->where('status', $task->status)
            ->update(['status' => $status, 'revision' => $revision + 1, 'updated_at' => $at] + $fields);
        if ($changed !== 1) {
            return false;
        }

        DB::table('work_task_transitions')->insert([
            'task_id' => $task->id,
            'revision' => $revision + 1,
            'actor_user_id' => $actor->getKey(),
            'action' => $action,
            'old_status' => $task->status,
            'new_status' => $status,
            'reason' => $reason,
            'created_at' => $at,
        ]);

        return true;
    }
}
