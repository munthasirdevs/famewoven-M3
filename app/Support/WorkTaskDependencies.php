<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use SplQueue;
use stdClass;

final class WorkTaskDependencies
{
    public static function prerequisites(string $task): Builder
    {
        return DB::table('work_task_dependencies')->where('task_id', $task);
    }

    public static function unfinishedQuery(): Builder
    {
        return DB::table('work_task_dependencies as task_links')
            ->join('work_tasks as prerequisite_tasks', 'prerequisite_tasks.id', '=', 'task_links.prerequisite_task_id')
            ->where('prerequisite_tasks.status', '!=', 'done');
    }

    /** The caller holds the workspace lock used by all task relationship writes. */
    public static function wouldCreateCycle(int $workspace, string $task, string $prerequisite): bool
    {
        if ($task === $prerequisite) {
            return true;
        }

        $dependencies = DB::table('work_task_dependencies as links')
            ->join('work_tasks as waiting', 'waiting.id', '=', 'links.task_id')
            ->join('work_projects as waiting_project', 'waiting_project.id', '=', 'waiting.project_id')
            ->join('work_tasks as prerequisite', 'prerequisite.id', '=', 'links.prerequisite_task_id')
            ->join('work_projects as prerequisite_project', 'prerequisite_project.id', '=', 'prerequisite.project_id')
            ->where('waiting_project.workspace_id', $workspace)->where('prerequisite_project.workspace_id', $workspace)
            ->select(['links.task_id', 'links.prerequisite_task_id']);

        $requiredChildren = DB::table('work_task_subtasks as links')
            ->join('work_tasks as parent', 'parent.id', '=', 'links.parent_task_id')
            ->join('work_tasks as child', 'child.id', '=', 'links.child_task_id')
            ->join('work_projects as project', 'project.id', '=', 'parent.project_id')
            ->whereColumn('parent.project_id', 'child.project_id')
            ->where('project.workspace_id', $workspace)->where('links.is_required', true)
            ->select(['links.parent_task_id as task_id', 'links.child_task_id as prerequisite_task_id']);

        $outgoing = $dependencies->unionAll($requiredChildren)->get()->groupBy('task_id');

        $unvisited = new SplQueue;
        $unvisited->enqueue($prerequisite);
        $visited = [$prerequisite => true];
        while (! $unvisited->isEmpty()) {
            foreach ($outgoing->get($unvisited->dequeue(), []) as $link) {
                $next = $link->prerequisite_task_id;
                if ($next === $task) {
                    return true;
                }
                if (! isset($visited[$next])) {
                    $visited[$next] = true;
                    $unvisited->enqueue($next);
                }
            }
        }

        return false;
    }

    public static function hasPlannedConflict(stdClass $waiting, stdClass $prerequisite, string $today): bool
    {
        if ($waiting->start_date === null || $prerequisite->status === 'done') {
            return false;
        }

        $dueDay = match ($prerequisite->deadline_kind) {
            'date' => $prerequisite->due_on,
            'time' => $prerequisite->due_at !== null ? substr($prerequisite->due_at, 0, 10) : null,
            default => null,
        };

        return $waiting->start_date <= $today || ($dueDay !== null && $waiting->start_date <= $dueDay);
    }
}
