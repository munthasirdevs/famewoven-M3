<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\WorkTaskDiscussion;
use App\Support\WorkTaskWorkflow;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class ClientWorkController extends Controller
{
    private const HEADERS = WorkTaskDiscussion::HEADERS;

    public function __construct(private readonly PortalSession $sessions) {}

    public function index(Request $request): Response
    {
        return $this->inClient($request, function (User $actor, int $workspace): Response {
            $shared = WorkTaskDiscussion::clientTasks($workspace, (int) $actor->getKey())
                ->orderByDesc('shares.created_at')->orderByDesc('shares.id')
                ->paginate(20, ['shares.task_id', 'shares.client_title', 'tasks.status']);

            return $this->view('index', ['sharedTasks' => $shared]);
        });
    }

    public function show(Request $request, string $task): Response
    {
        return $this->inClient($request, function (User $actor, int $workspace) use ($task): Response {
            $client = (int) $actor->getKey();
            $share = $this->share($workspace, $client, $task);

            return $this->view('show', [
                'sharedTask' => $share,
                'comments' => WorkTaskDiscussion::clientComments($workspace, $client, $share->task_id, $share->id),
                'commentSubmissionId' => (string) Str::uuid(),
                'clientActorId' => $client,
            ]);
        });
    }

    public function storeComment(Request $request, string $task): Response
    {
        return $this->inClient($request, function (User $actor, int $workspace) use ($request, $task): Response {
            $returnUrl = route('portal.client.work.tasks.show', ['task' => strtolower($task)]);
            $changed = DB::transaction(function () use ($request, $actor, $workspace, $task, $returnUrl): bool {
                DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first(['id']);
                $fresh = User::query()->lockForUpdate()->find($actor->getKey());
                abort_unless($fresh?->isActive() && $fresh->hasRole('client') && $fresh->auth_epoch === $actor->auth_epoch, 403, '', self::HEADERS);
                $share = $this->share($workspace, (int) $fresh->getKey(), $task, lock: true);
                abort_if($share->archived_at !== null, 409, 'This conversation is closed.', self::HEADERS);
                $input = $request->isJson() ? $request->json()->all() : $request->post();
                try {
                    $values = Validator::make($input, [
                        'body' => ['required', 'string', 'max:3000'],
                        'submission_id' => ['required', 'string', 'uuid'],
                        'client_share_id' => ['prohibited'],
                        'mention_id' => ['prohibited'],
                    ])->validate();
                } catch (ValidationException $error) {
                    throw $error->redirectTo($returnUrl);
                }

                return WorkTaskDiscussion::post($share->task_id, (int) $fresh->getKey(), $values['submission_id'], $values['body'], $share->id, null);
            }, attempts: 3);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', $changed ? 'Comment posted.' : 'Comment already posted.');
        });
    }

    private function share(int $workspace, int $client, string $task, bool $lock = false): stdClass
    {
        $query = WorkTaskDiscussion::clientTasks($workspace, $client)->where('shares.task_id', strtolower($task));
        $record = ($lock ? $query->lockForUpdate() : $query)->first([
            'shares.id', 'shares.task_id', 'shares.client_title', 'shares.client_summary', 'tasks.status', 'projects.archived_at',
        ]);
        abort_if($record === null, 404, '', self::HEADERS);

        return $record;
    }

    private function inClient(Request $request, Closure $action): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->isActive() && $actor->hasRole('client')
            && $this->sessions->portal($request) === Portal::Client, 403, '', self::HEADERS);

        try {
            return $action($actor, Workspace::defaultId());
        } catch (QueryException|JsonException $error) {
            Log::warning('Client Work unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() ? response()->json(['message' => 'Work is temporarily unavailable.'], 503, self::HEADERS)
                : $this->view('unavailable', [], 503);
        }
    }

    private function view(string $page, array $data, int $status = 200): Response
    {
        return response()->view('client.work.'.$page, [
            'portal' => Portal::Client, 'statuses' => WorkTaskWorkflow::STATUSES,
        ] + $data, $status)->withHeaders(self::HEADERS);
    }
}
