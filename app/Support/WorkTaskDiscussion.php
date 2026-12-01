<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkTaskDiscussion
{
    public const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public static function clientTasks(int $workspace, int $client): Builder
    {
        return DB::table('work_task_client_shares as shares')->join('work_tasks as tasks', 'tasks.id', '=', 'shares.task_id')
            ->join('work_projects as projects', 'projects.id', '=', 'tasks.project_id')
            ->where('projects.workspace_id', $workspace)->where('shares.client_user_id', $client);
    }

    public static function staffComments(string $task): LengthAwarePaginator
    {
        return self::comments($task)
            ->leftJoin('users as authors', 'authors.id', '=', 'comments.author_user_id')
            ->leftJoin('work_task_client_shares as shares', function (JoinClause $share): void {
                $share->on('shares.id', '=', 'comments.client_share_id')->on('shares.task_id', '=', 'comments.task_id');
            })
            ->leftJoin('users as clients', 'clients.id', '=', 'shares.client_user_id')
            ->leftJoin('work_task_comment_mentions as mentions', 'mentions.comment_id', '=', 'comments.id')
            ->leftJoin('users as mentioned', 'mentioned.id', '=', 'mentions.mentioned_user_id')
            ->paginate(15, ['comments.id', 'comments.body', 'comments.created_at', 'comments.client_share_id',
                'authors.name as author_name', 'clients.name as shared_client_name', 'mentioned.name as mention_name'], 'comment_page');
    }

    public static function clientComments(int $workspace, int $client, string $task, string $share): LengthAwarePaginator
    {
        return self::comments($task)->where('comments.client_share_id', $share)
            ->whereExists(self::clientTasks($workspace, $client)->whereColumn('shares.id', 'comments.client_share_id')
                ->whereColumn('shares.task_id', 'comments.task_id')->selectRaw('1'))
            ->paginate(15, ['comments.id', 'comments.body', 'comments.created_at', 'comments.author_user_id'], 'comment_page');
    }

    /** Call only after checking the actor, task, and comment audience under the workspace lock. */
    public static function post(string $task, int $actor, string $submission, string $body, ?string $clientShare, ?int $mention): bool
    {
        $identity = ['task_id' => $task, 'author_user_id' => $actor, 'submission_id' => strtolower($submission)];
        $hash = hash('sha256', json_encode([$body, $clientShare, $mention], JSON_THROW_ON_ERROR));
        $existing = DB::table('work_task_comments')->where($identity)->lockForUpdate()->first(['request_hash']);
        if ($existing !== null) {
            abort_unless(hash_equals($existing->request_hash, $hash), 409, 'This comment submission was already used. Reload the task to post a different comment.', self::HEADERS);

            return false;
        }

        $id = (string) Str::uuid();
        DB::table('work_task_comments')->insert($identity + [
            'id' => $id, 'body' => $body, 'client_share_id' => $clientShare, 'request_hash' => $hash,
            'created_at' => Date::now('UTC')->toDateTimeString(),
        ]);
        if ($mention !== null) {
            DB::table('work_task_comment_mentions')->insert(['comment_id' => $id, 'mentioned_user_id' => $mention]);
        }

        return true;
    }

    private static function comments(string $task): Builder
    {
        return DB::table('work_task_comments as comments')->where('comments.task_id', $task)
            ->orderByDesc('comments.created_at')->orderByDesc('comments.id');
    }
}
