<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class WorkController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    private const STATUSES = ['backlog' => 'Backlog', 'todo' => 'To do', 'in_progress' => 'In progress'];

    private const DETAILS = [
        'title' => ['required', 'string', 'max:160'],
        'description' => ['nullable', 'string', 'max:2000'],
    ];

    public function __construct(private readonly PortalSession $sessions) {}

    public function index(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace): Response {
            $projects = $this->projectDetails($this->projects($actor, $role, $workspace), $actor, $role)
                ->orderByDesc('work_projects.created_at')->orderByDesc('work_projects.id')->paginate(25);

            return $this->view('index', ['projects' => $projects, 'canCreateProject' => $actor->can('create-work')]);
        });
    }

    public function createProject(Request $request): Response
    {
        return $this->inAdmin($request, fn (): Response => $this->view('projects.create', [
            'submissionId' => (string) Str::uuid(),
        ]));
    }

    public function storeProject(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request): Response {
            $returnUrl = route('admin.work.projects.create');
            [$input, $submission, $hash] = $this->submission($request, $returnUrl);
            $id = $this->write($actor, function (User $current) use ($workspace, $input, $submission, $hash, $returnUrl): string {
                $identity = ['workspace_id' => $workspace, 'created_by' => $current->getKey(), 'submission_id' => $submission];
                $existing = DB::table('work_projects')->where($identity)->lockForUpdate()->first(['id', 'request_hash']);
                if ($existing !== null) {
                    return $this->replay($existing, $hash);
                }

                $data = $this->validateInput($input, self::DETAILS, $returnUrl);

                return $this->insert('work_projects', $identity + [
                    'owner_user_id' => $current->getKey(),
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'request_hash' => $hash,
                ]);
            });

            return redirect()->route('admin.work.projects.show', ['project' => $id], 303)->withHeaders(self::HEADERS);
        });
    }

    public function showProject(Request $request, string $project): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($project): Response {
            $record = $this->project($actor, $role, $workspace, $project);
            $tasks = $this->tasks($actor, $role, $workspace)->where('work_tasks.project_id', $record->id)
                ->orderByDesc('work_tasks.created_at')->orderByDesc('work_tasks.id')
                ->paginate(25)->through($this->schedule(...));

            return $this->view('projects.show', [
                'project' => $record,
                'tasks' => $tasks,
                'canCreateTask' => $this->managesProject($actor, $role, $record),
            ]);
        });
    }

    public function createTask(Request $request, string $project): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($project): Response {
            $record = $this->project($actor, $role, $workspace, $project, managed: true);

            return $this->view('tasks.create', [
                'project' => $record,
                'assignees' => User::query()->staff()->where('status', AccountStatus::Active->value)->orderBy('name')->orderBy('id')->pluck('name', 'id')->all(),
                'statuses' => self::STATUSES,
                'submissionId' => (string) Str::uuid(),
            ]);
        });
    }

    public function storeTask(Request $request, string $project): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $project): Response {
            $returnUrl = route('admin.work.tasks.create', ['project' => $project]);
            [$input, $submission, $hash] = $this->submission($request, $returnUrl);
            $id = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $project, $input, $submission, $hash, $returnUrl): string {
                $record = $this->requiredRow($this->projects($current, $currentRole, $workspace, managed: true)
                    ->where('work_projects.id', strtolower($project))->lockForUpdate());
                $identity = ['project_id' => $record->id, 'created_by' => $current->getKey(), 'submission_id' => $submission];
                $existing = DB::table('work_tasks')->where($identity)->lockForUpdate()->first(['id', 'request_hash']);
                if ($existing !== null) {
                    return $this->replay($existing, $hash);
                }

                $data = $this->validateInput($input, $this->taskRules($input), $returnUrl);
                $assignee = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
                if ($assignee !== null) {
                    $this->assertAssignee($workspace, $assignee, $returnUrl);
                }
                $kind = $data['deadline_kind'];

                return $this->insert('work_tasks', $identity + [
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'assignee_user_id' => $assignee,
                    'status' => $data['status'],
                    'start_date' => $data['start_date'] ?? null,
                    'deadline_kind' => $kind,
                    'due_on' => $kind === 'date' ? $data['due_date'] : null,
                    'due_at' => $kind === 'time' ? $data['due_date'].' '.$data['due_time'].':00' : null,
                    'due_timezone' => $kind === 'time' ? 'UTC' : null,
                    'request_hash' => $hash,
                ]);
            });

            return redirect()->route('admin.work.tasks.show', ['task' => $id], 303)->withHeaders(self::HEADERS);
        });
    }

    public function showTask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($task): Response {
            $item = $this->requiredRow($this->tasks($actor, $role, $workspace)->where('work_tasks.id', strtolower($task)));
            $record = $this->project($actor, $role, $workspace, $item->project_id);

            return $this->view('tasks.show', ['project' => $record, 'task' => $this->schedule($item)]);
        });
    }

    private function projects(User $actor, string $role, int $workspace, bool $managed = false): Builder
    {
        $query = DB::table('work_projects')->where('work_projects.workspace_id', $workspace);
        if ($this->administrator($role)) {
            return $query;
        }
        if ($managed) {
            return $query->where('work_projects.owner_user_id', $actor->getKey());
        }

        return $query->where(function (Builder $visible) use ($actor, $role): void {
            $visible->whereExists(fn (Builder $assigned) => $assigned->selectRaw('1')->from('work_tasks')
                ->whereColumn('work_tasks.project_id', 'work_projects.id')->where('work_tasks.assignee_user_id', $actor->getKey()));
            if ($role === User::ROLE_EDITOR) {
                $visible->orWhere('work_projects.owner_user_id', $actor->getKey());
            }
        });
    }

    private function projectDetails(Builder $query, User $actor, string $role): Builder
    {
        $query->leftJoin('users as owners', 'owners.id', '=', 'work_projects.owner_user_id')
            ->select(['work_projects.id', 'work_projects.title', 'work_projects.owner_user_id', 'work_projects.created_at', 'owners.name as owner_name']);

        return match (true) {
            $this->administrator($role) => $query->addSelect('work_projects.description'),
            $role === User::ROLE_EDITOR => $query->selectRaw('CASE WHEN work_projects.owner_user_id = ? THEN work_projects.description ELSE NULL END AS description', [$actor->getKey()]),
            default => $query->selectRaw('NULL AS description'),
        };
    }

    private function project(User $actor, string $role, int $workspace, string $id, bool $managed = false): stdClass
    {
        $query = $this->projects($actor, $role, $workspace, $managed)->where('work_projects.id', strtolower($id));

        return $this->requiredRow($this->projectDetails($query, $actor, $role));
    }

    private function tasks(User $actor, string $role, int $workspace): Builder
    {
        $query = DB::table('work_tasks')->join('work_projects as projects', 'projects.id', '=', 'work_tasks.project_id')
            ->where('projects.workspace_id', $workspace)
            ->leftJoin('users as assignees', 'assignees.id', '=', 'work_tasks.assignee_user_id')
            ->leftJoin('users as creators', 'creators.id', '=', 'work_tasks.created_by')
            ->select([
                'work_tasks.id', 'work_tasks.project_id', 'work_tasks.title', 'work_tasks.description', 'work_tasks.status',
                'work_tasks.assignee_user_id', 'work_tasks.start_date', 'work_tasks.deadline_kind', 'work_tasks.due_on', 'work_tasks.due_at',
                'work_tasks.due_timezone', 'work_tasks.created_at', 'assignees.name as assignee_name', 'creators.name as creator_name',
            ]);

        if ($this->administrator($role)) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($actor, $role): void {
            $visible->where('work_tasks.assignee_user_id', $actor->getKey());
            if ($role === User::ROLE_EDITOR) {
                $visible->orWhere('projects.owner_user_id', $actor->getKey());
            }
        });
    }

    private function schedule(stdClass $task): stdClass
    {
        $deadlineDate = $task->due_on ?? ($task->due_at !== null ? substr($task->due_at, 0, 10) : null);
        $task->schedule_warning = $task->start_date !== null && $deadlineDate !== null && $deadlineDate < $task->start_date;
        $task->unassigned_active = $task->assignee_user_id === null && in_array($task->status, ['todo', 'in_progress'], true);

        return $task;
    }

    private function managesProject(User $actor, string $role, stdClass $project): bool
    {
        return $this->administrator($role)
            || ($role === User::ROLE_EDITOR && (int) $project->owner_user_id === (int) $actor->getKey());
    }

    private function administrator(string $role): bool
    {
        return in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true);
    }

    private function assertAssignee(int $workspace, int $id, string $returnUrl): void
    {
        $account = User::query()->staff()->where('status', AccountStatus::Active->value)
            ->lockForUpdate()->find($id, ['id', 'status']);
        $roles = $account?->memberships()->where('workspace_id', $workspace)->lockForUpdate()->pluck('role')->all() ?? [];
        if (! $account?->isActive() || array_intersect(array_keys(User::roles()), $roles) === []) {
            throw ValidationException::withMessages(['assignee_id' => 'Choose an active staff member in this workspace.'])->redirectTo($returnUrl);
        }
    }

    private function taskRules(array $input): array
    {
        return self::DETAILS + [
            'status' => ['required', 'string', Rule::in(array_keys(self::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'start_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'deadline_kind' => ['required', 'string', Rule::in(['none', 'date', 'time'])],
            'due_date' => [Rule::excludeIf(! in_array($input['deadline_kind'] ?? null, ['date', 'time'], true)), 'required', 'string', 'date_format:Y-m-d'],
            'due_time' => ['exclude_unless:deadline_kind,time', 'required', 'string', 'date_format:H:i'],
        ];
    }

    private function inAdmin(Request $request, Closure $action): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        try {
            $role = $actor->staffRole();
            abort_if($role === null, 403, '', self::HEADERS);

            return $action($actor, $role, Workspace::defaultId());
        } catch (QueryException|JsonException $error) {
            Log::warning('Work workspace unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() ? response()->json(['message' => 'Work is temporarily unavailable.'], 503, self::HEADERS)
                : $this->view('unavailable', [], 503);
        }
    }

    private function write(User $actor, Closure $action): string
    {
        return DB::transaction(function () use ($actor, $action): string {
            $fresh = User::query()->lockForUpdate()->find($actor->getKey());
            $role = $fresh?->staffRole();
            abort_unless($role !== null && $fresh->isActive() && $fresh->auth_epoch === $actor->auth_epoch
                && Gate::forUser($fresh)->allows('create-work'), 403, '', self::HEADERS);

            return $action($fresh, $role);
        }, attempts: 3);
    }

    private function submission(Request $request, string $returnUrl): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->post();
        $validated = $this->validateInput($input, ['submission_id' => ['required', 'string', 'uuid']], $returnUrl);
        unset($input['_token'], $input['submission_id']);
        ksort($input);

        return [$input, strtolower($validated['submission_id']), hash('sha256', json_encode($input, JSON_THROW_ON_ERROR))];
    }

    private function validateInput(array $input, array $rules, string $returnUrl): array
    {
        try {
            return Validator::make($input, $rules)->validate();
        } catch (ValidationException $error) {
            throw $error->redirectTo($returnUrl);
        }
    }

    private function insert(string $table, array $data): string
    {
        $id = (string) Str::uuid();
        $now = now();
        DB::table($table)->insert($data + ['id' => $id, 'created_at' => $now, 'updated_at' => $now]);

        return $id;
    }

    private function replay(stdClass $record, string $hash): string
    {
        abort_unless(hash_equals($record->request_hash, $hash), 409, 'This submission was already used. Open a new form to submit different details.', self::HEADERS);

        return $record->id;
    }

    private function requiredRow(Builder $query): stdClass
    {
        $record = $query->first();
        abort_if($record === null, 404, '', self::HEADERS);

        return $record;
    }

    private function view(string $page, array $data, int $status = 200): Response
    {
        return response()->view('admin.work.'.$page, ['portal' => Portal::Admin] + $data, $status)->withHeaders(self::HEADERS);
    }
}
