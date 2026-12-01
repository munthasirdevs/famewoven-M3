<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use stdClass;

final class WorkTaskRecurrences
{
    public const FREQUENCIES = ['daily' => 1, 'weekly' => 7];

    public static function occurrence(string $date, string $time, string $timezone): ?CarbonImmutable
    {
        $input = $date.' '.$time;
        $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $input, new DateTimeZone('UTC'));
        if ($local === false || $local->format('Y-m-d H:i') !== $input) {
            return null;
        }

        $wallTime = $local->getTimestamp();
        $zone = new DateTimeZone($timezone);
        $offsets = array_unique(array_column($zone->getTransitions($wallTime - 172800, $wallTime + 172800) ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $instant = CarbonImmutable::createFromTimestampUTC($wallTime - $offset);
            if ($instant->setTimezone($zone)->format('Y-m-d H:i') === $input) {
                $matches[$instant->getTimestamp()] = $instant;
            }
        }
        ksort($matches);

        return array_values($matches)[0] ?? null;
    }

    public static function run(int $workspace): array
    {
        $now = Date::now('UTC')->toImmutable();
        $counts = ['created' => 0, 'held' => 0];
        self::due($workspace, $now)->select('rules.id')->eachById(function (stdClass $candidate) use ($workspace, $now, &$counts): void {
            $outcome = DB::transaction(function () use ($workspace, $now, $candidate): ?string {
                DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first(['id']);
                $rule = self::due($workspace, $now)->where('rules.id', $candidate->id)->lockForUpdate()->first([
                    'rules.*', 'projects.id as project_id', 'projects.owner_user_id',
                    'templates.title', 'templates.description', 'templates.priority', 'templates.assignee_user_id',
                    'templates.review_required', 'templates.reviewer_user_id',
                ]);
                if ($rule === null) {
                    return null;
                }

                $creator = User::query()->lockForUpdate()->find($rule->created_by);
                if ($creator === null || ! Gate::forUser($creator)->allows('create-work')
                    || ($creator->staffRole() === User::ROLE_EDITOR && (int) $rule->owner_user_id !== (int) $creator->getKey())) {
                    self::hold($rule, $now, 'The scheduling account can no longer manage this project.');

                    return 'held';
                }
                $reviewer = $rule->review_required ? self::activeStaff($rule->reviewer_user_id) : null;
                if ($rule->review_required && $reviewer === null) {
                    self::hold($rule, $now, 'The task template needs an active reviewer.');

                    return 'held';
                }

                return self::generate($rule, $workspace, $now);
            }, attempts: 3);
            if ($outcome !== null) {
                $counts[$outcome]++;
            }
        }, column: 'rules.id', alias: 'id');

        return $counts;
    }

    /** Advance stale occurrences at the moment a manager explicitly reopens scheduling. */
    public static function skipMissed(string $project, CarbonImmutable $now): void
    {
        $rules = DB::table('work_task_recurrences as rules')->join('work_tasks as templates', 'templates.id', '=', 'rules.template_task_id')
            ->where('templates.project_id', $project)->whereNull('rules.disabled_at')->where('rules.next_at', '<=', $now->toDateTimeString())
            ->lockForUpdate()->get(['rules.*']);
        foreach ($rules as $rule) {
            self::advance($rule, $now);
        }
    }

    private static function due(int $workspace, CarbonImmutable $now): Builder
    {
        return DB::table('work_task_recurrences as rules')->join('work_tasks as templates', 'templates.id', '=', 'rules.template_task_id')
            ->join('work_projects as projects', 'projects.id', '=', 'templates.project_id')
            ->where('projects.workspace_id', $workspace)->whereNull('projects.archived_at')->whereNull('projects.paused_at')
            ->whereNull('rules.disabled_at')->where('rules.next_at', '<=', $now->toDateTimeString());
    }

    private static function generate(stdClass $rule, int $workspace, CarbonImmutable $now): ?string
    {
        $identity = ['recurrence_id' => $rule->id, 'scheduled_at' => $rule->next_at];
        $receipts = DB::table('work_task_recurrence_occurrences');
        if ((clone $receipts)->where($identity)->exists()) {
            self::advance($rule, $now);

            return null;
        }

        $id = (string) Str::uuid();
        $submission = Uuid::uuid5($rule->id, $rule->next_at)->toString();
        $assigned = self::activeStaff($rule->assignee_user_id);
        $stamp = $now->toDateTimeString();
        DB::table('work_tasks')->insert([
            'id' => $id, 'project_id' => $rule->project_id, 'created_by' => $rule->created_by, 'assignee_user_id' => $assigned,
            'title' => $rule->title, 'description' => $rule->description, 'priority' => $rule->priority,
            'review_required' => $rule->review_required, 'reviewer_user_id' => $rule->review_required ? $rule->reviewer_user_id : null,
            'status' => $assigned === null ? 'backlog' : 'todo', 'start_date' => $rule->next_local_date, 'deadline_kind' => 'none',
            'submission_id' => $submission, 'request_hash' => hash('sha256', 'work-recurrence:'.$submission),
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
        $receipts->insert($identity + ['task_id' => $id, 'created_at' => $stamp]);
        if ($assigned !== null) {
            WorkTaskNotices::recordAssignment($id, $assigned, 1, $workspace);
        }
        self::advance($rule, $now);

        return 'created';
    }

    private static function advance(stdClass $rule, CarbonImmutable $now): void
    {
        $cycleDays = self::FREQUENCIES[$rule->frequency];
        $first = CarbonImmutable::parse($rule->next_local_date, 'UTC')->startOfDay();
        $today = CarbonImmutable::parse($now->setTimezone($rule->timezone)->toDateString(), 'UTC')->startOfDay();
        $cycles = max(1, (int) floor($first->diffInDays($today, false) / $cycleDays));
        do {
            $localDate = $first->addDays($cycles * $cycleDays)->toDateString();
            $next = self::occurrence($localDate, $rule->local_time, $rule->timezone);
            $cycles++;
        } while ($next === null || $next <= $now);

        DB::table('work_task_recurrences')->where('id', $rule->id)->update([
            'next_local_date' => $localDate, 'next_at' => $next->toDateTimeString(), 'updated_at' => $now->toDateTimeString(),
        ]);
    }

    private static function activeStaff(mixed $id): ?int
    {
        if ($id === null) {
            return null;
        }
        $member = User::query()->lockForUpdate()->find($id);

        return $member !== null && Gate::forUser($member)->allows('view-work') ? (int) $member->getKey() : null;
    }

    private static function hold(stdClass $rule, CarbonImmutable $now, string $reason): void
    {
        DB::table('work_task_recurrences')->where('id', $rule->id)->update([
            'disabled_at' => $now->toDateTimeString(), 'hold_reason' => $reason, 'updated_at' => $now->toDateTimeString(),
            'revision' => min((int) $rule->revision + 1, 4294967295),
        ]);
    }
}
