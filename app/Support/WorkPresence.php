<?php

namespace App\Support;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use stdClass;

final class WorkPresence
{
    public const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public const AVAILABILITY = ['available' => 'Available', 'busy' => 'Busy', 'away' => 'Away'];

    public static function interval(): int
    {
        return max(5, (int) config('work.presence.heartbeat_seconds'));
    }

    public static function checkIn(User $actor, int $workspace, bool $interacted): void
    {
        DB::transaction(function () use ($actor, $workspace, $interacted): void {
            $fresh = User::query()->lockForUpdate()->find($actor->getKey());
            abort_unless($fresh !== null && $fresh->auth_epoch === $actor->auth_epoch
                && Gate::forUser($fresh)->allows('view-work'), 403, '', self::HEADERS);

            $identity = ['workspace_id' => $workspace, 'user_id' => $fresh->getKey()];
            $query = DB::table('work_presence')->where($identity);
            $presence = (clone $query)->lockForUpdate()->first(['auth_epoch', 'checked_at', 'interacted_at']);
            $sameSessionEpoch = $presence !== null && $presence->auth_epoch === $fresh->auth_epoch;
            $timestamp = Date::now('UTC')->toDateTimeString();
            $seen = $sameSessionEpoch && $presence->checked_at !== null ? max($timestamp, $presence->checked_at) : $timestamp;
            $lastInteraction = $sameSessionEpoch ? $presence->interacted_at : null;
            if ($interacted) {
                $lastInteraction = $lastInteraction !== null ? max($timestamp, $lastInteraction) : $timestamp;
            }

            $values = ['auth_epoch' => $fresh->auth_epoch, 'checked_at' => $seen, 'interacted_at' => $lastInteraction];
            if ($presence === null) {
                DB::table('work_presence')->insert($identity + $values);
            } else {
                $query->update($values);
            }
        }, attempts: 3);
    }

    public static function projectContacts(stdClass $project, int $workspace): Paginator
    {
        $contacts = DB::table('users')->where('users.status', AccountStatus::Active->value)
            ->whereExists(fn (Builder $membership) => $membership->selectRaw('1')->from('workspace_memberships')
                ->whereColumn('workspace_memberships.user_id', 'users.id')->where('workspace_memberships.workspace_id', $workspace)
                ->whereIn('workspace_memberships.role', array_keys(User::roles())))
            ->where(function (Builder $visible) use ($project): void {
                $visible->where('users.id', $project->owner_user_id)
                    ->orWhereExists(fn (Builder $task) => $task->selectRaw('1')->from('work_tasks')
                        ->where('work_tasks.project_id', $project->id)->whereIn('work_tasks.status', array_keys(WorkTaskWorkflow::ACTIVE_STATES))
                        ->where(fn (Builder $involved) => $involved->whereColumn('work_tasks.assignee_user_id', 'users.id')
                            ->orWhere(fn (Builder $review) => $review->where('work_tasks.review_required', true)
                                ->whereColumn('work_tasks.reviewer_user_id', 'users.id'))));
            })->leftJoin('work_presence as presence', function (JoinClause $join) use ($workspace): void {
                $join->on('presence.user_id', '=', 'users.id')->where('presence.workspace_id', $workspace);
            })->orderBy('users.name')->orderBy('users.id')->simplePaginate(25, [
                'users.id', 'users.name', 'users.auth_epoch', 'presence.auth_epoch as reported_epoch', 'presence.checked_at',
                'presence.interacted_at', 'presence.manual_availability',
            ], 'contacts_page');

        $now = Date::now('UTC')->toImmutable();
        $offline = $now->subSeconds(max(1, (int) config('work.presence.offline_seconds')))->toDateTimeString();
        $recent = $now->subSeconds(max(1, (int) config('work.presence.recent_seconds')))->toDateTimeString();

        return $contacts->through(static function (stdClass $person) use ($offline, $recent): array {
            $contact = ['id' => (int) $person->id, 'name' => $person->name, 'state' => self::state($person, $offline, $recent)];
            $availability = self::AVAILABILITY[$person->manual_availability] ?? null;

            return $availability === null ? $contact : $contact + ['availability' => $availability];
        });
    }

    public static function availability(int $workspace, int $user): ?string
    {
        return DB::table('work_presence')->where(['workspace_id' => $workspace, 'user_id' => $user])->value('manual_availability');
    }

    public static function setAvailability(User $actor, int $workspace, ?string $availability): void
    {
        DB::transaction(function () use ($actor, $workspace, $availability): void {
            $fresh = User::query()->lockForUpdate()->find($actor->getKey());
            abort_unless($fresh !== null && $fresh->auth_epoch === $actor->auth_epoch
                && Gate::forUser($fresh)->allows('view-work'), 403, '', self::HEADERS);
            DB::table('work_presence')->updateOrInsert(['workspace_id' => $workspace, 'user_id' => $fresh->getKey()], [
                'manual_availability' => $availability,
            ]);
        }, attempts: 3);
    }

    private static function state(stdClass $person, string $offlineCutoff, string $recentCutoff): string
    {
        if ($person->auth_epoch !== $person->reported_epoch || $person->checked_at === null) {
            return 'unknown';
        }
        if ($person->checked_at <= $offlineCutoff) {
            return 'offline';
        }

        return $person->interacted_at !== null && $person->interacted_at > $recentCutoff ? 'active_recently' : 'away';
    }
}
