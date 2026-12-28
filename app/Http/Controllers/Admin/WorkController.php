<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\WorkProjectLifecycle;
use App\Support\WorkTaskActivity;
use App\Support\WorkTaskDependencies;
use App\Support\WorkTaskDiscussion;
use App\Support\WorkTaskFilters;
use App\Support\WorkTaskNotices;
use App\Support\WorkTaskWorkflow;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeZone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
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

    private const DETAILS = [
        'title' => ['required', 'string', 'max:160'],
        'description' => ['nullable', 'string', 'max:2000'],
    ];

    public function __construct(private readonly PortalSession $sessions) {}

    public function index(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request): Response {
            $showArchived = $request->query('project_state') === 'archived';
            $scope = $this->projects($actor, $role, $workspace)->when(
                $showArchived,
                fn (Builder $query) => $query->whereNotNull('work_projects.archived_at'),
                fn (Builder $query) => $query->whereNull('work_projects.archived_at'),
            );
            $projects = $this->projectDetails($scope, $actor, $role)
                ->orderByDesc('work_projects.created_at')->orderByDesc('work_projects.id')->paginate(25);
            if ($showArchived) {
                $projects->appends(['project_state' => 'archived']);
            }

            return $this->view('index', [
                'projects' => $projects,
                'canCreateProject' => ! $showArchived && $actor->can('create-work'),
                'showArchived' => $showArchived,
                'workOverview' => $this->workOverview($actor, $role, $workspace),
            ]);
        });
    }

    public function browse(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request): Response {
            [$projects, $assignees] = $this->filterChoices($actor, $role, $workspace);
            $filters = $this->checkedFilters($request->query(), $projects, $assignees);
            $view = $filters['view'] ?? 'list';
            $now = Date::now('UTC')->toImmutable();
            $asOf = $now->toDateTimeString();
            $query = $this->tasks($actor, $role, $workspace);
            if ($view === 'mine') {
                $query->where('work_tasks.assignee_user_id', $actor->getKey());
            }
            WorkTaskFilters::apply($query, $filters, $asOf, array_keys(WorkTaskWorkflow::ACTIVE_STATES));

            $month = null;
            if ($view === 'calendar') {
                $month = isset($filters['month']) ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'], 'UTC') : $now->startOfMonth();
                $filters['month'] = $month->format('Y-m');
                WorkTaskFilters::withinDates($query, $month->toDateString(), $month->endOfMonth()->toDateString());
            }
            $tasks = WorkTaskFilters::order($query, $filters['sort'] ?? 'created')->paginate(25)->appends($filters)
                ->through(fn (stdClass $task): stdClass => $this->schedule($task, $actor, $role, $asOf));

            return $this->view('tasks.index', [
                'taskView' => $view,
                'taskFilters' => $filters,
                'tasks' => $tasks,
                'projects' => $projects,
                'assignees' => $assignees,
                'statuses' => WorkTaskWorkflow::STATUSES,
                'priorities' => WorkTaskFilters::PRIORITIES,
                'calendarMonth' => $month?->format('Y-m'),
                'previousMonth' => $month !== null && ($month->year > 0 || $month->month > 1) ? $month->subMonth()->format('Y-m') : null,
                'nextMonth' => $month !== null && ($month->year < 9999 || $month->month < 12) ? $month->addMonth()->format('Y-m') : null,
                'savedFilters' => $this->savedFilters($actor, $workspace, $projects, $assignees),
            ]);
        });
    }

    public function saveFilters(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request): Response {
            $input = $this->body($request);
            $filters = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $input): array {
                [$projects, $assignees] = $this->filterChoices($current, $currentRole, $workspace);
                $filters = $this->checkedFilters($input, $projects, $assignees);
                DB::table('work_task_preferences')->updateOrInsert(
                    ['workspace_id' => $workspace, 'user_id' => $current->getKey()],
                    ['filters' => json_encode($filters, JSON_THROW_ON_ERROR)],
                );

                return $filters;
            }, ability: 'view-work');

            return redirect()->route('admin.work.tasks.index', $filters, 303)->withHeaders(self::HEADERS)
                ->with('workStatus', 'Personal task filters saved.');
        });
    }

    public function moveTask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $body = $this->body($request);
            $context = $request->query();
            [$filters, $changed] = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $body, $context): array {
                [$record] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true);
                $filters = $this->moveContext($current, $currentRole, $workspace, $context);
                $data = $this->validateInput($body, [
                    'status' => ['required', 'string', Rule::in(array_keys(WorkTaskWorkflow::STARTER_STATES))],
                    'revision' => ['required', 'integer', 'min:1', 'max:4294967295'],
                ], route('admin.work.tasks.index', $filters));

                $this->assertCurrentRevision((int) $record->revision === (int) $data['revision']);
                abort_unless(isset(WorkTaskWorkflow::STARTER_STATES[$record->status]), 409, 'This task cannot be moved from its current status.', self::HEADERS);
                $changed = $record->status !== $data['status'];
                if ($changed) {
                    $this->assertCurrentRevision(WorkTaskWorkflow::record($record, $current, 'move', $data['status']));
                }

                return [$filters, $changed];
            }, workspace: $workspace);

            return redirect()->route('admin.work.tasks.index', $filters, 303)->withHeaders(self::HEADERS)
                ->with('workStatus', $changed ? 'Task moved.' : 'Task status is unchanged.');
        });
    }

    public function transitionTask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $body = $this->body($request);
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $body, $returnUrl): void {
                [$record, $project] = $this->lockTask($current, $currentRole, $workspace, $task);
                $action = is_string($body['action'] ?? null) ? WorkTaskWorkflow::ACTIONS[$body['action']] ?? [] : [];
                $data = $this->validateInput($body, [
                    'action' => ['required', 'string', Rule::in(array_keys(WorkTaskWorkflow::ACTIONS))],
                    'revision' => ['required', 'integer', 'min:1', 'max:4294967295'],
                    'reason' => [Rule::requiredIf($action['requires_reason'] ?? false), 'nullable', 'string', 'max:1000'],
                    'blocker_user_id' => ['exclude_unless:action,block', 'required', 'integer', 'min:1'],
                ], $returnUrl);

                $manager = $this->managesProject($current, $currentRole, $project);
                $reviewOverride = Gate::forUser($current)->allows('approve-any-task-review');
                abort_unless(WorkTaskWorkflow::allowsActor($record, $current, $action, $manager, $reviewOverride), 403, '', self::HEADERS);
                $this->assertCurrentRevision((int) $record->revision === (int) $data['revision']);
                abort_unless(WorkTaskWorkflow::allowsState($record, $action), 409, 'This action is unavailable for the current task status.', self::HEADERS);

                $reason = $data['reason'] ?? null;
                $fields = match ($data['action']) {
                    'block' => ['blocker_user_id' => (int) $data['blocker_user_id'], 'block_reason' => $reason],
                    'unblock' => ['blocker_user_id' => null, 'block_reason' => null],
                    default => [],
                };
                if ($data['action'] === 'block') {
                    $this->assertActiveStaff($workspace, $fields['blocker_user_id'], 'blocker_user_id', $returnUrl);
                }
                if ($action['to'] === 'done') {
                    $problem = WorkTaskWorkflow::completionProblem($record, $workspace);
                    abort_if($problem !== null, 409, $problem ?? '', self::HEADERS);
                }

                $this->assertCurrentRevision(WorkTaskWorkflow::record($record, $current, $data['action'], $action['to'], $reason, $fields));
            }, ability: 'view-work', workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', 'Task status updated.');
        });
    }

    public function updateAssignment(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $input = $this->body($request);
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $changed = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $input, $returnUrl): bool {
                [$record] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true);
                $data = $this->validateInput($input, [
                    'revision' => ['required', 'integer', 'min:1', 'max:4294967295'],
                    'assignee_id' => ['present', 'nullable', 'integer', 'min:1'],
                ], $returnUrl);
                $revision = (int) $data['revision'];
                $this->assertCurrentRevision((int) $record->revision === $revision);
                $previous = isset($record->assignee_user_id) ? (int) $record->assignee_user_id : null;
                $assignee = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
                if ($previous === $assignee) {
                    return false;
                }

                abort_unless(isset(WorkTaskWorkflow::ACTIVE_STATES[$record->status]), 409, 'This task must be reopened before its assignment can change.', self::HEADERS);
                if ($assignee !== null) {
                    $this->assertActiveStaff($workspace, $assignee, 'assignee_id', $returnUrl);
                }

                $this->assertCurrentRevision($revision < 4294967295);
                $nextRevision = $revision + 1;
                $at = Date::now('UTC')->toDateTimeString();
                $updated = DB::table('work_tasks')->where('id', $record->id)->where('revision', $revision)
                    ->update(['assignee_user_id' => $assignee, 'revision' => $nextRevision, 'updated_at' => $at]);
                $this->assertCurrentRevision($updated === 1);
                DB::table('work_task_activity')->insert([
                    'task_id' => $record->id,
                    'actor_user_id' => $current->getKey(),
                    'revision' => $nextRevision,
                    'action' => 'assignment_changed',
                    'changes' => json_encode(['assignee_user_id' => ['old' => $previous, 'new' => $assignee]], JSON_THROW_ON_ERROR),
                    'created_at' => $at,
                ]);
                if ($assignee !== null) {
                    WorkTaskNotices::recordAssignment($record->id, $assignee, $nextRevision, $workspace);
                }

                return true;
            }, workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)
                ->with('workStatus', $changed ? 'Assignment updated.' : 'Assignment is unchanged.');
        });
    }

    public function editSchedule(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($task): Response {
            $record = $this->requiredRow($this->tasks($actor, $role, $workspace)->where('work_tasks.id', strtolower($task)));
            $project = $this->project($actor, $role, $workspace, $record->project_id, managed: true);
            $this->assertProjectOpen($project);
            $this->assertScheduleEditable($record);

            return $this->view('tasks.schedule', ['task' => $record, 'schedule' => $this->scheduleSnapshot($record), 'proposed' => null]);
        });
    }

    public function updateSchedule(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $task = strtolower($task);
            $returnUrl = route('admin.work.tasks.schedule.edit', ['task' => $task]);
            $input = $this->body($request);
            $result = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $input, $returnUrl): array|bool {
                [$record] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true);
                $this->assertScheduleEditable($record);
                $data = $this->validateInput($input, ['revision' => ['required', 'integer', 'min:1', 'max:4294967295']] + $this->scheduleRules($input), $returnUrl);
                $proposed = $this->scheduleValues($data);
                $schedule = $this->scheduleSnapshot($record);
                $revision = (int) $data['revision'];
                if ((int) $record->revision !== $revision) {
                    return ['task' => $record, 'schedule' => $schedule, 'proposed' => $proposed];
                }

                $changes = [];
                foreach ($proposed as $field => $value) {
                    if ($schedule[$field] !== $value) {
                        $changes[$field] = ['old' => $schedule[$field], 'new' => $value];
                    }
                }
                if ($changes === []) {
                    return false;
                }

                $this->assertCurrentRevision($revision < 4294967295);
                $at = Date::now('UTC')->toDateTimeString();
                $saved = DB::table('work_tasks')->where('id', $record->id)->where('revision', $revision)
                    ->update($proposed + ['revision' => $revision + 1, 'updated_at' => $at]);
                $this->assertCurrentRevision($saved === 1);
                DB::table('work_task_activity')->insert([
                    'task_id' => $record->id, 'actor_user_id' => $current->getKey(), 'revision' => $revision + 1,
                    'action' => 'schedule_changed', 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => $at,
                ]);

                return true;
            }, workspace: $workspace);

            if (is_array($result)) {
                return $request->expectsJson() ? response()->json([
                    'message' => 'Task dates changed while you were editing. Compare the current and proposed dates before saving again.',
                    'current_revision' => (int) $result['task']->revision,
                    'current' => $result['schedule'], 'proposed' => $result['proposed'],
                ], 409, self::HEADERS) : $this->view('tasks.schedule', $result, 409);
            }

            return redirect()->route('admin.work.tasks.show', ['task' => $task], 303)->withHeaders(self::HEADERS)
                ->with('workStatus', $result ? 'Task dates updated.' : 'Task dates are unchanged.');
        });
    }

    private function assertScheduleEditable(stdClass $task): void
    {
        abort_unless(isset(WorkTaskWorkflow::ACTIVE_STATES[$task->status]), 409, 'Reopen this task before changing its dates.', self::HEADERS);
    }

    private function scheduleSnapshot(stdClass $task): array
    {
        return [
            'start_date' => $task->start_date,
            'deadline_kind' => $task->deadline_kind,
            'due_on' => $task->due_on,
            'due_at' => $task->due_at,
            'due_timezone' => $task->due_timezone,
        ];
    }

    private function scheduleValues(array $data): array
    {
        $kind = $data['deadline_kind'];

        return [
            'start_date' => $data['start_date'] ?? null,
            'deadline_kind' => $kind,
            'due_on' => $kind === 'date' ? $data['due_date'] : null,
            'due_at' => $kind === 'time' ? $data['due_date'].' '.$data['due_time'].':00' : null,
            'due_timezone' => $kind === 'time' ? 'UTC' : null,
        ];
    }

    public function storeComment(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $input = $this->body($request);
            $posted = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $input, $returnUrl): bool {
                [$record] = $this->lockTask($current, $currentRole, $workspace, $task);
                $data = $this->validateInput($input, [
                    'body' => ['required', 'string', 'max:3000'],
                    'submission_id' => ['required', 'string', 'uuid'],
                    'client_share_id' => ['nullable', 'string', 'uuid'],
                    'mention_id' => ['nullable', 'integer', 'min:1'],
                ], $returnUrl);
                $share = isset($data['client_share_id']) ? strtolower($data['client_share_id']) : null;
                $mention = isset($data['mention_id']) ? (int) $data['mention_id'] : null;
                if ($mention !== null && $share !== null) {
                    throw ValidationException::withMessages(['mention_id' => 'Staff mentions are available in internal comments.'])->redirectTo($returnUrl);
                }
                if ($mention !== null) {
                    $this->assertMentionEligible($workspace, $record->id, $mention, $returnUrl);
                }
                if ($share !== null) {
                    $grant = DB::table('work_task_client_shares')->where(['task_id' => $record->id, 'id' => $share])
                        ->lockForUpdate()->first(['client_user_id']);
                    if ($grant === null || ! $this->activeClient($workspace, (int) $grant->client_user_id)) {
                        throw ValidationException::withMessages(['client_share_id' => 'Choose a current client share for this task.'])->redirectTo($returnUrl);
                    }
                }

                return WorkTaskDiscussion::post($record->id, (int) $current->getKey(), strtolower($data['submission_id']), $data['body'], $share, $mention);
            }, ability: 'view-work', workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', $posted ? 'Comment posted.' : 'Comment already posted.');
        });
    }

    public function storeShare(Request $request, string $task): Response
    {
        return $this->changeShare($request, $task);
    }

    public function destroyShare(Request $request, string $task, string $share): Response
    {
        return $this->changeShare($request, $task, strtolower($share));
    }

    private function changeShare(Request $request, string $task, ?string $share = null): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task, $share): Response {
            abort_unless($this->administrator($role), 403, '', self::HEADERS);
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $input = $this->body($request);
            $changed = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $share, $input, $returnUrl): bool {
                abort_unless($this->administrator($currentRole), 403, '', self::HEADERS);
                [$record] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true, allowArchived: $share !== null);
                $adding = $share === null;
                $rules = ['revision' => ['required', 'integer', 'min:1', 'max:4294967295']];
                if ($adding) {
                    $rules += [
                        'client_user_id' => ['required', 'integer', 'min:1'],
                        'client_title' => ['required', 'string', 'max:160'],
                        'client_summary' => ['nullable', 'string', 'max:3000'],
                    ];
                }
                $data = $this->validateInput($input, $rules, $returnUrl);
                $revision = (int) $data['revision'];
                $this->assertCurrentRevision((int) $record->revision === $revision);
                $shares = DB::table('work_task_client_shares')->where('task_id', $record->id);
                if ($adding) {
                    $client = (int) $data['client_user_id'];
                    if (! $this->activeClient($workspace, $client)) {
                        throw ValidationException::withMessages(['client_user_id' => 'Choose an active client in this workspace.'])->redirectTo($returnUrl);
                    }
                    $title = $data['client_title'];
                    $summary = $data['client_summary'] ?? null;
                    $existing = (clone $shares)->where('client_user_id', $client)->lockForUpdate()->first(['client_title', 'client_summary']);
                    if ($existing !== null) {
                        abort_unless($existing->client_title === $title && $existing->client_summary === $summary, 409, 'This client already has a different share for the task.', self::HEADERS);

                        return false;
                    }
                    $grantId = (string) Str::uuid();
                } else {
                    $grant = $this->requiredRow($shares->where('id', $share)->lockForUpdate()->select(['id', 'client_user_id']));
                    $grantId = $grant->id;
                    $client = (int) $grant->client_user_id;
                }

                $this->assertCurrentRevision($revision < 4294967295);
                $at = Date::now('UTC')->toDateTimeString();
                $saved = DB::table('work_tasks')->where('id', $record->id)->where('revision', $revision)
                    ->update(['revision' => $revision + 1, 'updated_at' => $at]);
                $this->assertCurrentRevision($saved === 1);
                if ($adding) {
                    DB::table('work_task_client_shares')->insert([
                        'id' => $grantId,
                        'task_id' => $record->id,
                        'client_user_id' => $client,
                        'client_title' => $title,
                        'client_summary' => $summary,
                        'shared_by' => $current->getKey(),
                        'created_at' => $at,
                    ]);
                } else {
                    $this->assertCurrentRevision($shares->delete() === 1);
                }

                DB::table('work_task_activity')->insert([
                    'task_id' => $record->id,
                    'actor_user_id' => $current->getKey(),
                    'revision' => $revision + 1,
                    'action' => $adding ? 'visibility_added' : 'visibility_removed',
                    'changes' => json_encode([
                        'client_user_id' => ['old' => $adding ? null : $client, 'new' => $adding ? $client : null],
                        'client_share_id' => ['old' => $adding ? null : $grantId, 'new' => $adding ? $grantId : null],
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => $at,
                ]);

                return true;
            }, workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', match (true) {
                ! $changed => 'Client share is unchanged.',
                $share === null => 'Task shared with client.',
                default => 'Client share removed.',
            });
        });
    }

    public function notifications(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace): Response {
            $visible = $this->tasks($actor, $role, $workspace)->select(['work_tasks.id', 'work_tasks.title']);
            $notices = DB::table('work_task_notices as notices')->joinSub($visible, 'notice_tasks', 'notice_tasks.id', '=', 'notices.task_id')
                ->where('notices.workspace_id', $workspace)->where('notices.recipient_user_id', $actor->getKey())
                ->orderByDesc('notices.id')->paginate(20, [
                    'notices.task_id', 'notice_tasks.title as task_title', 'notices.kind', 'notices.status', 'notices.attempts',
                    'notices.failure_reason', 'notices.created_at', 'notices.delivered_at',
                ]);

            return $this->view('notifications.index', [
                'notices' => $notices,
                'noticePreferences' => WorkTaskNotices::preferences($workspace, (int) $actor->getKey()),
            ]);
        });
    }

    public function saveNoticePreferences(Request $request): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request): Response {
            $returnUrl = route('admin.work.notifications.index');
            $preferences = $this->validateInput($this->body($request), [
                'assignment_enabled' => ['required', 'boolean'],
                'reminder_enabled' => ['required', 'boolean'],
            ], $returnUrl);
            $this->write($actor, function (User $current) use ($workspace, $preferences): void {
                DB::table('work_task_notice_preferences')
                    ->updateOrInsert(['workspace_id' => $workspace, 'user_id' => $current->getKey()], $preferences);
            }, ability: 'view-work', workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', 'Notification preferences saved.');
        });
    }

    public function storeDependency(Request $request, string $task): Response
    {
        return $this->changeDependency($request, $task);
    }

    public function destroyDependency(Request $request, string $task, string $prerequisite): Response
    {
        return $this->changeDependency($request, $task, $prerequisite);
    }

    private function changeDependency(Request $request, string $task, ?string $prerequisite = null): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task, $prerequisite): Response {
            $input = $this->body($request);
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $added = $prerequisite === null;
            $changed = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $prerequisite, $input, $returnUrl, $added): bool {
                [$waiting] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true);
                $rules = ['revision' => ['required', 'integer', 'min:1', 'max:4294967295']];
                if ($added) {
                    $rules['prerequisite_id'] = ['required', 'string', 'uuid'];
                }
                $data = $this->validateInput($input, $rules, $returnUrl);
                [$required] = $this->lockTask($current, $currentRole, $workspace, $prerequisite ?? $data['prerequisite_id'], allowArchived: true);

                $revision = (int) $data['revision'];
                $this->assertCurrentRevision((int) $waiting->revision === $revision);
                $edge = ['task_id' => $waiting->id, 'prerequisite_task_id' => $required->id];
                $link = WorkTaskDependencies::prerequisites($waiting->id)->where('prerequisite_task_id', $required->id);
                if ($link->exists() === $added) {
                    return false;
                }

                if ($added && WorkTaskDependencies::wouldCreateCycle($workspace, $waiting->id, $required->id)) {
                    throw ValidationException::withMessages(['prerequisite_id' => 'This prerequisite would create a circular dependency.'])->redirectTo($returnUrl);
                }
                abort_unless(isset(WorkTaskWorkflow::ACTIVE_STATES[$waiting->status]), 409, 'This task must be reopened before its prerequisites can change.', self::HEADERS);
                abort_if($added && $waiting->status === 'in_review' && $required->status !== 'done', 409, 'A task in review can only accept completed prerequisites.', self::HEADERS);

                $this->assertCurrentRevision($revision < 4294967295);
                $at = Date::now('UTC')->toDateTimeString();
                $updated = DB::table('work_tasks')->where('id', $waiting->id)->where('revision', $revision)
                    ->update(['revision' => $revision + 1, 'updated_at' => $at]);
                $this->assertCurrentRevision($updated === 1);
                if ($added) {
                    DB::table('work_task_dependencies')->insert($edge);
                } else {
                    $this->assertCurrentRevision($link->delete() === 1);
                }

                DB::table('work_task_activity')->insert([
                    'task_id' => $waiting->id,
                    'actor_user_id' => $current->getKey(),
                    'revision' => $revision + 1,
                    'action' => $added ? 'dependency_added' : 'dependency_removed',
                    'changes' => json_encode(['prerequisite_id' => [
                        'old' => $added ? null : $required->id, 'new' => $added ? $required->id : null,
                    ]], JSON_THROW_ON_ERROR),
                    'created_at' => $at,
                ]);

                return true;
            }, workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', match (true) {
                ! $changed => 'Task prerequisites are unchanged.',
                $added => 'Prerequisite added.',
                default => 'Prerequisite removed.',
            });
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
            $asOf = Date::now('UTC')->toDateTimeString();
            $visibleTasks = $this->tasks($actor, $role, $workspace)->where('work_tasks.project_id', $record->id);
            $topLevel = $this->deliverables(clone $visibleTasks);
            $tasks = $visibleTasks
                ->orderByDesc('work_tasks.created_at')->orderByDesc('work_tasks.id')
                ->paginate(25)->through(fn (stdClass $task): stdClass => $this->schedule($task, $actor, $role, $asOf));
            $manager = $this->managesProject($actor, $role, $record);
            $lifecycle = WorkProjectLifecycle::state($record);

            return $this->view('projects.show', [
                'project' => $record,
                'tasks' => $tasks,
                'taskProgress' => $this->progress($topLevel, 'work_tasks.status', 'done'),
                'priorities' => WorkTaskFilters::PRIORITIES,
                'canCreateTask' => $manager && $lifecycle !== 'archived',
                'canManageProjectState' => $manager,
                'projectState' => $lifecycle,
                'canArchiveProject' => $manager && $lifecycle !== 'archived' && WorkProjectLifecycle::canArchive($record->id),
                'projectEvents' => $manager ? $this->projectEvents($record->id, $workspace) : null,
            ]);
        });
    }

    public function createTask(Request $request, string $project): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($project): Response {
            $record = $this->project($actor, $role, $workspace, $project, managed: true);
            $this->assertProjectOpen($record);

            return $this->taskCreationView($record, $workspace);
        });
    }

    public function createSubtask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($task): Response {
            $parent = $this->requiredRow($this->tasks($actor, $role, $workspace)->where('work_tasks.id', strtolower($task))
                ->select(['work_tasks.id', 'work_tasks.title', 'work_tasks.project_id', 'work_tasks.status']));
            $project = $this->project($actor, $role, $workspace, $parent->project_id, managed: true);
            $this->assertProjectOpen($project);
            $this->assertBreakdownEditable($parent);

            return $this->taskCreationView($project, $workspace, $parent);
        });
    }

    private function taskCreationView(stdClass $project, int $workspace, ?stdClass $parent = null): Response
    {
        $staff = $this->activeStaffChoices($workspace);

        return $this->view('tasks.create', [
            'project' => $project,
            'parentTask' => $parent,
            'canRequireSubtask' => $parent?->status !== 'in_review',
            'assignees' => $staff,
            'reviewers' => $staff,
            'statuses' => WorkTaskWorkflow::STARTER_STATES,
            'priorities' => WorkTaskFilters::PRIORITIES,
            'submissionId' => (string) Str::uuid(),
        ]);
    }

    public function storeTask(Request $request, string $project): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $project): Response {
            $returnUrl = route('admin.work.tasks.create', ['project' => $project]);
            [$input, $submission, $hash] = $this->submission($request, $returnUrl);
            $id = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $project, $input, $submission, $hash, $returnUrl): string {
                $record = $this->requiredRow($this->projects($current, $currentRole, $workspace, managed: true)
                    ->where('work_projects.id', strtolower($project))->lockForUpdate());
                $this->assertProjectOpen($record);

                return $this->persistTask($current, $workspace, $record->id, $input, $submission, $hash, $returnUrl);
            }, workspace: $workspace);

            return redirect()->route('admin.work.tasks.show', ['task' => $id], 303)->withHeaders(self::HEADERS);
        });
    }

    public function storeSubtask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $task = strtolower($task);
            $returnUrl = route('admin.work.tasks.subtasks.create', ['task' => $task]);
            [$input, $submission, $hash] = $this->submission($request, $returnUrl, context: "subtask\0".$task."\0");
            $id = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $input, $submission, $hash, $returnUrl): string {
                [$parent] = $this->lockTask($current, $currentRole, $workspace, $task, managed: true);

                return $this->persistTask($current, $workspace, $parent->project_id, $input, $submission, $hash, $returnUrl, $parent);
            }, workspace: $workspace);

            return redirect()->route('admin.work.tasks.show', ['task' => $id], 303)->withHeaders(self::HEADERS);
        });
    }

    private function persistTask(User $actor, int $workspace, string $project, array $input, string $submission, string $hash, string $returnUrl, ?stdClass $parent = null): string
    {
        $identity = ['project_id' => $project, 'created_by' => $actor->getKey(), 'submission_id' => $submission];
        $existing = DB::table('work_tasks')->where($identity)->lockForUpdate()->first(['id', 'request_hash']);
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        $rules = $this->taskRules($input);
        if ($parent !== null) {
            $this->assertBreakdownEditable($parent);
            $rules['is_required'] = ['sometimes', 'required', 'boolean'];
        }
        $data = $this->validateInput($input, $rules, $returnUrl);
        $required = (bool) ($data['is_required'] ?? true);
        abort_if($parent?->status === 'in_review' && $required, 409, 'A task in review can only accept optional subtasks.', self::HEADERS);
        $assignee = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
        $reviewer = isset($data['reviewer_id']) ? (int) $data['reviewer_id'] : null;
        if ($assignee !== null) {
            $this->assertActiveStaff($workspace, $assignee, 'assignee_id', $returnUrl);
        }
        if ($reviewer !== null && $reviewer !== $assignee) {
            $this->assertActiveStaff($workspace, $reviewer, 'reviewer_id', $returnUrl);
        }
        $id = $this->insert('work_tasks', $identity + [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assignee_user_id' => $assignee,
            'review_required' => $reviewer !== null,
            'reviewer_user_id' => $reviewer,
            'status' => $data['status'],
            'priority' => $data['priority'] ?? 'normal',
            'request_hash' => $hash,
        ] + $this->scheduleValues($data));
        if ($parent !== null) {
            DB::table('work_task_subtasks')->insert(['parent_task_id' => $parent->id, 'child_task_id' => $id, 'is_required' => $required]);
        }
        if ($assignee !== null) {
            WorkTaskNotices::recordAssignment($id, $assignee, 1, $workspace);
        }

        return $id;
    }

    public function storeChecklistItem(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task): Response {
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            [$input, $submission, $hash] = $this->submission($request, $returnUrl);
            $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $input, $submission, $hash, $returnUrl): void {
                [$record, $project] = $this->lockTask($current, $currentRole, $workspace, $task);
                abort_unless($this->managesChecklist($current, $currentRole, $project, $record), 403, '', self::HEADERS);
                $identity = ['task_id' => $record->id, 'created_by' => $current->getKey(), 'submission_id' => $submission];
                $existing = DB::table('work_task_checklist_items')->where($identity)->lockForUpdate()->first(['id', 'request_hash']);
                if ($existing !== null) {
                    $this->replay($existing, $hash);

                    return;
                }

                $this->assertBreakdownEditable($record);
                $data = $this->validateInput($input, ['title' => self::DETAILS['title']], $returnUrl);
                $this->insert('work_task_checklist_items', $identity + ['title' => $data['title'], 'request_hash' => $hash]);
            }, ability: 'view-work', workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', 'Checklist item saved.');
        });
    }

    public function updateChecklistItem(Request $request, string $task, string $item): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($request, $task, $item): Response {
            $input = $this->body($request);
            $returnUrl = route('admin.work.tasks.show', ['task' => strtolower($task)]);
            $changed = $this->write($actor, function (User $current, string $currentRole) use ($workspace, $task, $item, $input, $returnUrl): bool {
                [$record, $project] = $this->lockTask($current, $currentRole, $workspace, $task);
                abort_unless($this->managesChecklist($current, $currentRole, $project, $record), 403, '', self::HEADERS);
                $query = DB::table('work_task_checklist_items')->where('task_id', $record->id)->where('id', strtolower($item));
                $checklistItem = $this->requiredRow((clone $query)->lockForUpdate()->select(['is_checked', 'revision']));
                $this->assertBreakdownEditable($record);
                $data = $this->validateInput($input, [
                    'checked' => ['required', 'boolean'],
                    'revision' => ['required', 'integer', 'min:1', 'max:4294967295'],
                ], $returnUrl);
                $revision = (int) $data['revision'];
                $this->assertCurrentRevision((int) $checklistItem->revision === $revision, 'checklist item');
                $checked = (bool) $data['checked'];
                if ((bool) $checklistItem->is_checked === $checked) {
                    return false;
                }

                $this->assertCurrentRevision($revision < 4294967295, 'checklist item');
                $saved = $query->where('revision', $revision)->update([
                    'is_checked' => $checked, 'revision' => $revision + 1, 'updated_at' => Date::now('UTC')->toDateTimeString(),
                ]);
                $this->assertCurrentRevision($saved === 1, 'checklist item');

                return true;
            }, ability: 'view-work', workspace: $workspace);

            return redirect()->to($returnUrl, 303, self::HEADERS)
                ->with('workStatus', $changed ? 'Checklist item updated.' : 'Checklist item is unchanged.');
        });
    }

    public function showTask(Request $request, string $task): Response
    {
        return $this->inAdmin($request, function (User $actor, string $role, int $workspace) use ($task): Response {
            $item = $this->requiredRow($this->tasks($actor, $role, $workspace)->where('work_tasks.id', strtolower($task))
                ->leftJoin('users as reviewers', 'reviewers.id', '=', 'work_tasks.reviewer_user_id')
                ->leftJoin('users as blockers', 'blockers.id', '=', 'work_tasks.blocker_user_id')
                ->addSelect([
                    'work_tasks.review_required', 'work_tasks.reviewer_user_id', 'reviewers.name as reviewer_name',
                    'work_tasks.blocker_user_id', 'blockers.name as blocker_name', 'work_tasks.block_reason',
                ]));
            $record = $this->project($actor, $role, $workspace, $item->project_id);
            $item->review_required = (bool) $item->review_required;
            $manager = $this->managesProject($actor, $role, $record);
            $item->available_actions = $record->archived_at !== null ? [] : WorkTaskWorkflow::availableActions(
                $item, $actor, $manager, $actor->can('approve-any-task-review'),
            );
            $editable = $record->archived_at === null && isset(WorkTaskWorkflow::ACTIVE_STATES[$item->status]);
            $asOf = Date::now('UTC')->toDateTimeString();
            $item = $this->schedule($item, $actor, $role, $asOf);
            $canManageAssignment = $editable && $manager;
            $staffChoices = $canManageAssignment ? $this->activeStaffChoices($workspace) : [];
            $canManageRecurrence = $manager && $record->archived_at === null;
            $recurrence = $canManageRecurrence ? DB::table('work_task_recurrences')->where('template_task_id', $item->id)->first([
                'revision', 'frequency', 'timezone', 'local_time', 'next_local_date', 'next_at', 'disabled_at', 'hold_reason',
            ]) : null;

            return $this->view('tasks.show', [
                'project' => $record,
                'task' => $item,
                'statuses' => WorkTaskWorkflow::STATUSES,
                'priorities' => WorkTaskFilters::PRIORITIES,
                'blockers' => isset($item->available_actions['block']) ? $staffChoices : [],
                'transitions' => $this->taskTransitions($item->id, $workspace),
                'activities' => $this->taskActivities($actor, $role, $workspace, $item->id),
                'canManageAssignment' => $canManageAssignment,
                'canEditSchedule' => $editable && $manager,
                'canManageRecurrence' => $canManageRecurrence,
                'recurrence' => $recurrence,
                'recurrenceTimezones' => $canManageRecurrence && ($recurrence === null || $recurrence->disabled_at !== null)
                    ? DateTimeZone::listIdentifiers() : [],
                'assignmentChoices' => $staffChoices,
                'canCreateSubtask' => $editable && $manager,
                'canEditChecklist' => $editable && $this->managesChecklist($actor, $role, $record, $item),
                'checklistSubmissionId' => (string) Str::uuid(),
            ] + $this->taskDiscussion($role, $workspace, $record, $item)
                + $this->taskBreakdown($actor, $role, $workspace, $item)
                + $this->taskDependencies($actor, $role, $workspace, $item, $editable && $manager, substr($asOf, 0, 10)));
        });
    }

    private function taskDiscussion(string $role, int $workspace, stdClass $project, stdClass $task): array
    {
        $canManageShares = $this->administrator($role);
        $clients = $this->activeMembers($workspace, Portal::Client->roles());
        $grants = DB::table('work_task_client_shares as shares')->join('users as clients', 'clients.id', '=', 'shares.client_user_id')
            ->where('shares.task_id', $task->id)->orderBy('clients.name')->orderBy('shares.id');
        $participants = array_filter([$task->assignee_user_id, $task->review_required ? $task->reviewer_user_id : null]);
        $staffRoles = array_keys(User::roles());
        $mentions = User::query()->where('users.status', AccountStatus::Active->value)
            ->whereHas('memberships', fn (EloquentBuilder $memberships) => $memberships->where('workspace_id', $workspace)
                ->where(function (EloquentBuilder $grants) use ($project, $participants, $staffRoles): void {
                    $grants->whereIn('role', [User::ROLE_ADMIN])
                        ->orWhere(fn (EloquentBuilder $owner) => $owner->where('users.id', $project->owner_user_id)->where('role', User::ROLE_STAFF))
                        ->orWhere(fn (EloquentBuilder $participant) => $participant->whereIn('users.id', $participants)->whereIn('role', $staffRoles));
                }));

        return [
            'comments' => WorkTaskDiscussion::staffComments($task->id),
            'commentSubmissionId' => (string) Str::uuid(),
            'mentionChoices' => $mentions->orderBy('users.name')->orderBy('users.id')->pluck('users.name', 'users.id')->all(),
            'clientShareChoices' => (clone $grants)->whereIn('shares.client_user_id', (clone $clients)->select('users.id'))
                ->pluck('clients.name', 'shares.id')->all(),
            'canManageShares' => $canManageShares,
            'shares' => $canManageShares ? $grants->get([
                'shares.id', 'shares.client_user_id', 'shares.client_title', 'shares.client_summary', 'shares.created_at', 'clients.name as client_name',
            ]) : collect(),
            'clientChoices' => $canManageShares && $project->archived_at === null
                ? $clients->orderBy('users.name')->orderBy('users.id')->pluck('users.name', 'users.id')->all() : [],
        ];
    }

    private function taskDependencies(User $actor, string $role, int $workspace, stdClass $task, bool $canManage, string $today): array
    {
        $scope = $this->tasks($actor, $role, $workspace);
        $fields = ['work_tasks.id', 'work_tasks.title', 'work_tasks.status', 'projects.title as project_title'];
        $prerequisites = (clone $scope)->join('work_task_dependencies as links', 'links.prerequisite_task_id', '=', 'work_tasks.id')
            ->where('links.task_id', $task->id)->select([...$fields, 'work_tasks.deadline_kind', 'work_tasks.due_on', 'work_tasks.due_at'])
            ->orderBy('projects.title')->orderBy('work_tasks.title')->orderBy('work_tasks.id')->paginate(15, pageName: 'prerequisite_page')
            ->through(function (stdClass $prerequisite) use ($task, $today): stdClass {
                $prerequisite->planned_conflict = $task->waiting_on_prerequisite && WorkTaskDependencies::hasPlannedConflict($task, $prerequisite, $today);

                return $prerequisite;
            });
        $dependents = (clone $scope)->join('work_task_dependencies as links', 'links.task_id', '=', 'work_tasks.id')
            ->where('links.prerequisite_task_id', $task->id)->select($fields)
            ->orderBy('projects.title')->orderBy('work_tasks.title')->orderBy('work_tasks.id')->paginate(15, pageName: 'dependent_page');
        $hiddenWaiting = $task->waiting_on_prerequisite && ! $this->administrator($role) && $this->unfinishedPrerequisites()
            ->where('task_links.task_id', $task->id)->where('prerequisite_projects.workspace_id', $workspace)
            ->whereNotIn('task_links.prerequisite_task_id', (clone $scope)->select('work_tasks.id'))->exists();
        $choices = $canManage ? $scope->where('work_tasks.id', '<>', $task->id)
            ->whereNotIn('work_tasks.id', WorkTaskDependencies::prerequisites($task->id)->select('prerequisite_task_id'))
            ->when($task->status === 'in_review', fn (Builder $query) => $query->where('work_tasks.status', 'done'))
            ->select($fields)->orderBy('projects.title')->orderBy('work_tasks.title')->orderBy('work_tasks.id')->get()
            ->mapWithKeys(fn (stdClass $choice): array => [$choice->id => $choice->title.' · '.$choice->project_title])->all() : [];

        return [
            'prerequisites' => $prerequisites,
            'dependents' => $dependents,
            'hiddenPrerequisiteWaiting' => $hiddenWaiting,
            'canManageDependencies' => $canManage,
            'dependencyChoices' => $choices,
        ];
    }

    private function taskBreakdown(User $actor, string $role, int $workspace, stdClass $task): array
    {
        $scope = $this->tasks($actor, $role, $workspace)->where('work_tasks.project_id', $task->project_id);
        $parent = (clone $scope)->join('work_task_subtasks as links', 'links.parent_task_id', '=', 'work_tasks.id')
            ->where('links.child_task_id', $task->id)->select(['work_tasks.id', 'work_tasks.title', 'work_tasks.status'])->first();
        $children = $scope->join('work_task_subtasks as links', 'links.child_task_id', '=', 'work_tasks.id')
            ->where('links.parent_task_id', $task->id);
        $required = (clone $children)->where('links.is_required', true);
        $checklist = DB::table('work_task_checklist_items')->where('task_id', $task->id);

        return [
            'parentTask' => $parent,
            'subtasks' => $children->select([
                'work_tasks.id', 'work_tasks.title', 'work_tasks.status', 'assignees.name as assignee_name', 'links.is_required',
            ])->orderBy('work_tasks.created_at')->orderBy('work_tasks.id')->paginate(15, pageName: 'subtask_page'),
            'subtaskProgress' => $this->progress($required, 'work_tasks.status', 'done'),
            'checklist' => (clone $checklist)->orderBy('created_at')->orderBy('id')->paginate(15, [
                'id', 'title', 'is_checked', 'revision',
            ], 'checklist_page'),
            'checklistProgress' => $this->progress($checklist, 'is_checked', true),
        ];
    }

    private function workOverview(User $actor, string $role, int $workspace): array
    {
        $scope = $this->tasks($actor, $role, $workspace);
        $activeStates = array_keys(WorkTaskWorkflow::ACTIVE_STATES);
        $active = (clone $scope)->whereIn('work_tasks.status', $activeStates);
        $asOf = Date::now('UTC')->toDateTimeString();
        $overdue = WorkTaskFilters::apply(clone $scope, ['overdue' => '1'], $asOf, $activeStates)->count('work_tasks.id');
        $blocked = (clone $active)->where(fn (Builder $waiting) => $waiting->where('work_tasks.status', 'blocked')
            ->orWhereExists($this->unfinishedPrerequisites()->whereColumn('task_links.task_id', 'work_tasks.id')
                ->whereColumn('prerequisite_projects.workspace_id', 'projects.workspace_id')->selectRaw('1')))->count('work_tasks.id');

        $assignments = $active->select('work_tasks.assignee_user_id')->selectRaw('COUNT(*) AS active_tasks')
            ->groupBy('work_tasks.assignee_user_id')->orderByDesc('active_tasks')->orderBy('work_tasks.assignee_user_id')
            ->paginate(15, pageName: 'workload_page');
        $assigneeIds = $assignments->pluck('assignee_user_id')->filter()->values()->all();
        $assignees = $assigneeIds === [] ? [] : $this->activeMembers($workspace, array_keys(User::roles()))
            ->whereIn('users.id', $assigneeIds)->pluck('users.name', 'users.id')->all();

        return [
            'progress' => $this->progress($this->deliverables($scope), 'work_tasks.status', 'done'),
            'overdue' => $overdue,
            'blocked' => $blocked,
            'assignments' => $assignments->through(static fn (stdClass $assignment): stdClass => (object) [
                'assignee_name' => $assignment->assignee_user_id === null ? 'Unassigned' : ($assignees[$assignment->assignee_user_id] ?? 'Former staff member'),
                'active_tasks' => (int) $assignment->active_tasks,
            ]),
        ];
    }

    private function deliverables(Builder $query): Builder
    {
        return $query->where('work_tasks.status', '<>', 'cancelled')
            ->whereNotExists(fn (Builder $parent) => $parent->selectRaw('1')->from('work_task_subtasks')
                ->whereColumn('work_task_subtasks.child_task_id', 'work_tasks.id'));
    }

    private function progress(Builder $query, string $column, string|bool $completed): array
    {
        $field = $query->getGrammar()->wrap($column);
        $counts = $query->select([])->selectRaw('COUNT(*) AS total, SUM(CASE WHEN '.$field.' = ? THEN 1 ELSE 0 END) AS done', [$completed])->first();

        return ['done' => (int) $counts->done, 'total' => (int) $counts->total];
    }

    private function managesChecklist(User $actor, string $role, stdClass $project, stdClass $task): bool
    {
        return $this->managesProject($actor, $role, $project) || (int) $task->assignee_user_id === (int) $actor->getKey();
    }

    private function assertBreakdownEditable(stdClass $task): void
    {
        abort_unless(isset(WorkTaskWorkflow::ACTIVE_STATES[$task->status]), 409, 'This task must be reopened before its subtasks or checklist can change.', self::HEADERS);
    }

    private function taskTransitions(string $task, int $workspace): LengthAwarePaginator
    {
        $currentStaff = DB::table('workspace_memberships')->select('user_id')->distinct()
            ->where('workspace_id', $workspace)->whereIn('role', array_keys(User::roles()));

        return DB::table('work_task_transitions as transitions')->where('transitions.task_id', $task)
            ->leftJoinSub($currentStaff, 'staff', 'staff.user_id', '=', 'transitions.actor_user_id')
            ->leftJoin('users as actors', function (JoinClause $join): void {
                $join->on('actors.id', '=', 'staff.user_id')->where('actors.status', AccountStatus::Active->value);
            })->orderByDesc('transitions.revision')->paginate(15, [
                'transitions.revision', 'transitions.actor_user_id', 'transitions.action', 'transitions.old_status',
                'transitions.new_status', 'transitions.reason', 'transitions.created_at', 'actors.name as actor_name',
            ], 'history_page');
    }

    private function taskActivities(User $actor, string $role, int $workspace, string $task): LengthAwarePaginator
    {
        $activities = WorkTaskActivity::page($task);
        if ($activities->isEmpty()) {
            return $activities;
        }

        $staffIds = array_unique([...$activities->pluck('actor_user_id')->all(), ...WorkTaskActivity::referenceIds($activities, 'assignee_user_id')]);
        $staff = $this->activeMembers($workspace, array_keys(User::roles()))->whereIn('users.id', $staffIds)->pluck('users.name', 'users.id')->all();
        $prerequisiteIds = WorkTaskActivity::referenceIds($activities, 'prerequisite_id');
        $prerequisites = $prerequisiteIds !== [] ? $this->tasks($actor, $role, $workspace)->whereIn('work_tasks.id', $prerequisiteIds)
            ->select(['work_tasks.id', 'work_tasks.title'])->pluck('work_tasks.title', 'work_tasks.id')->all() : [];
        $clients = [];
        if ($this->administrator($role)) {
            $clientIds = WorkTaskActivity::referenceIds($activities, 'client_user_id');
            $clients = $clientIds === [] ? [] : $this->activeMembers($workspace, Portal::Client->roles())
                ->whereIn('users.id', $clientIds)->pluck('users.name', 'users.id')->all();
        }

        return $activities->through(fn (stdClass $event): stdClass => WorkTaskActivity::present($event, $staff, $prerequisites, $clients));
    }

    private function filterChoices(User $actor, string $role, int $workspace): array
    {
        $projects = $this->projects($actor, $role, $workspace)->orderBy('work_projects.title')->orderBy('work_projects.id')
            ->pluck('work_projects.title', 'work_projects.id')->all();
        $assignees = $this->tasks($actor, $role, $workspace)->select(['work_tasks.assignee_user_id', 'assignees.name'])
            ->whereNotNull('assignees.id')->distinct()->orderBy('assignees.name')->orderBy('work_tasks.assignee_user_id')
            ->pluck('name', 'assignee_user_id')->all();

        return [$projects, $assignees];
    }

    private function checkedFilters(array $input, array $projects, array $assignees): array
    {
        try {
            $filters = WorkTaskFilters::normalize($input, array_keys(WorkTaskWorkflow::STATUSES));
            if (isset($filters['project']) && ! array_key_exists($filters['project'], $projects)) {
                throw ValidationException::withMessages(['project' => 'Choose a project from the task list.']);
            }
            if (isset($filters['assignee']) && $filters['assignee'] !== 'unassigned' && ! array_key_exists($filters['assignee'], $assignees)) {
                throw ValidationException::withMessages(['assignee' => 'Choose an assignee from the task list.']);
            }

            return $filters;
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.work.tasks.index'));
        }
    }

    private function savedFilters(User $actor, int $workspace, array $projects, array $assignees): ?array
    {
        $saved = DB::table('work_task_preferences')->where('workspace_id', $workspace)->where('user_id', $actor->getKey())->value('filters');
        if ($saved === null) {
            return null;
        }

        try {
            $input = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);

            return is_array($input) ? $this->checkedFilters($input, $projects, $assignees) : null;
        } catch (JsonException|ValidationException) {
            return null;
        }
    }

    private function moveContext(User $actor, string $role, int $workspace, array $context): array
    {
        if ($context === []) {
            return [];
        }

        try {
            [$projects, $assignees] = $this->filterChoices($actor, $role, $workspace);

            return $this->checkedFilters($context, $projects, $assignees);
        } catch (ValidationException) {
            return [];
        }
    }

    private function assertCurrentRevision(bool $current, string $record = 'task'): void
    {
        abort_unless($current, 409, 'This '.$record.' changed. Reload the task view to try again.', self::HEADERS);
    }

    private function lockTask(User $actor, string $role, int $workspace, string $id, bool $managed = false, bool $allowArchived = false): array
    {
        $id = strtolower($id);
        $reference = $this->requiredRow($this->tasks($actor, $role, $workspace)->where('work_tasks.id', $id)->select('work_tasks.project_id'));
        $project = $this->requiredRow($this->projects($actor, $role, $workspace, $managed)->where('work_projects.id', $reference->project_id)
            ->lockForUpdate()->select(['work_projects.id', 'work_projects.owner_user_id', 'work_projects.archived_at']));
        $task = $this->requiredRow(DB::table('work_tasks')->where('id', $id)->where('project_id', $project->id)->lockForUpdate());
        abort_unless($this->managesProject($actor, $role, $project) || (int) $task->assignee_user_id === (int) $actor->getKey()
            || ($task->review_required && (int) $task->reviewer_user_id === (int) $actor->getKey()), 404, '', self::HEADERS);
        if (! $allowArchived) {
            $this->assertProjectOpen($project);
        }

        return [$task, $project];
    }

    private function assertProjectOpen(stdClass $project): void
    {
        abort_if($project->archived_at !== null, 409, 'Restore this project before changing its work.', self::HEADERS);
    }

    private function projectEvents(string $project, int $workspace): LengthAwarePaginator
    {
        $staff = DB::table('workspace_memberships')->select('user_id')->distinct()
            ->where('workspace_id', $workspace)->whereIn('role', array_keys(User::roles()));

        return DB::table('work_project_events as events')->where('events.project_id', $project)
            ->leftJoinSub($staff, 'staff', 'staff.user_id', '=', 'events.actor_user_id')
            ->leftJoin('users as actors', function (JoinClause $join): void {
                $join->on('actors.id', '=', 'staff.user_id')->where('actors.status', AccountStatus::Active->value);
            })->orderByDesc('events.revision')->paginate(10, [
                'events.action', 'events.old_state', 'events.new_state', 'events.reason', 'events.created_at', 'actors.name as actor_name',
            ], 'project_activity_page');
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
            $visible->whereExists(fn (Builder $task) => $this->assignedOrReviewing(
                $task->selectRaw('1')->from('work_tasks')->whereColumn('work_tasks.project_id', 'work_projects.id'), $actor,
            ));
            if ($role === User::ROLE_STAFF && $actor->hasPage('create-work')) {
                $visible->orWhere('work_projects.owner_user_id', $actor->getKey());
            }
        });
    }

    private function projectDetails(Builder $query, User $actor, string $role): Builder
    {
        $query->leftJoin('users as owners', 'owners.id', '=', 'work_projects.owner_user_id')
            ->select(['work_projects.id', 'work_projects.title', 'work_projects.owner_user_id', 'work_projects.created_at',
                'work_projects.revision', 'work_projects.archived_at', 'work_projects.paused_at', 'owners.name as owner_name']);

        return match (true) {
            $this->administrator($role) => $query->addSelect('work_projects.description'),
            $role === User::ROLE_STAFF && $actor->hasPage('create-work') => $query->selectRaw('CASE WHEN work_projects.owner_user_id = ? THEN work_projects.description ELSE NULL END AS description', [$actor->getKey()]),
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
                'work_tasks.priority', 'work_tasks.revision', 'projects.title as project_title', 'projects.owner_user_id as project_owner_user_id',
                'work_tasks.assignee_user_id', 'work_tasks.start_date', 'work_tasks.deadline_kind', 'work_tasks.due_on', 'work_tasks.due_at',
                'work_tasks.due_timezone', 'work_tasks.created_at', 'assignees.name as assignee_name', 'creators.name as creator_name',
            ])->selectSub($this->unfinishedPrerequisites()->whereColumn('task_links.task_id', 'work_tasks.id')
            ->whereColumn('prerequisite_projects.workspace_id', 'projects.workspace_id')->selectRaw('1')->limit(1), 'waiting_on_prerequisite');

        if ($this->administrator($role)) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($actor, $role): void {
            $this->assignedOrReviewing($visible, $actor);
            if ($role === User::ROLE_STAFF && $actor->hasPage('create-work')) {
                $visible->orWhere('projects.owner_user_id', $actor->getKey());
            }
        });
    }

    private function assignedOrReviewing(Builder $query, User $actor): Builder
    {
        return $query->where(fn (Builder $involved) => $involved->where('work_tasks.assignee_user_id', $actor->getKey())
            ->orWhere(fn (Builder $review) => $review->where('work_tasks.review_required', true)
                ->where('work_tasks.reviewer_user_id', $actor->getKey())));
    }

    private function unfinishedPrerequisites(): Builder
    {
        return WorkTaskDependencies::unfinishedQuery()
            ->join('work_projects as prerequisite_projects', 'prerequisite_projects.id', '=', 'prerequisite_tasks.project_id');
    }

    private function schedule(stdClass $task, User $actor, string $role, string $asOf): stdClass
    {
        $deadlineDate = match ($task->deadline_kind) {
            'date' => $task->due_on,
            'time' => $task->due_at !== null ? substr($task->due_at, 0, 10) : null,
            default => null,
        };
        $active = isset(WorkTaskWorkflow::ACTIVE_STATES[$task->status]);
        $task->waiting_on_prerequisite = $active && (bool) $task->waiting_on_prerequisite;
        $task->due_calendar_date = $deadlineDate;
        $task->overdue = $active && $deadlineDate !== null && ($task->deadline_kind === 'date' ? $deadlineDate < substr($asOf, 0, 10) : $task->due_at < $asOf);
        $task->schedule_warning = $task->start_date !== null && $deadlineDate !== null && $deadlineDate < $task->start_date;
        $task->unassigned_active = $task->assignee_user_id === null && $active && $task->status !== 'backlog';
        $task->revision = (int) $task->revision;
        $canMove = isset(WorkTaskWorkflow::STARTER_STATES[$task->status]) && ($this->administrator($role)
            || ($role === User::ROLE_STAFF && $actor->hasPage('create-work') && (int) $task->project_owner_user_id === (int) $actor->getKey()));
        $task->board_moves = $canMove ? array_diff_key(WorkTaskWorkflow::STARTER_STATES, [$task->status => true]) : [];
        $task->can_move = $task->board_moves !== [];
        unset($task->project_owner_user_id);

        return $task;
    }

    private function managesProject(User $actor, string $role, stdClass $project): bool
    {
        return $this->administrator($role)
            || ($role === User::ROLE_STAFF && $actor->hasPage('create-work') && (int) $project->owner_user_id === (int) $actor->getKey());
    }

    private function administrator(string $role): bool
    {
        return $role === User::ROLE_ADMIN;
    }

    private function activeStaffChoices(int $workspace): array
    {
        return $this->activeMembers($workspace, array_keys(User::roles()))
            ->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    private function activeMembers(int $workspace, array $roles): EloquentBuilder
    {
        return User::query()->where('users.status', AccountStatus::Active->value)
            ->whereHas('memberships', fn (EloquentBuilder $membership) => $membership->where('workspace_id', $workspace)->whereIn('role', $roles));
    }

    private function activeClient(int $workspace, int $user): bool
    {
        $client = $this->activeMembers($workspace, Portal::Client->roles())->lockForUpdate()->find($user, ['users.id', 'users.status']);

        return $client?->isActive() ?? false;
    }

    private function assertMentionEligible(int $workspace, string $task, int $user, string $returnUrl): void
    {
        $member = $this->activeMembers($workspace, array_keys(User::roles()))->lockForUpdate()->find($user, ['users.id', 'users.status', 'users.staff_pages']);
        $role = $member?->staffRole();
        if ($role === null || ! $member->isActive() || ! $this->tasks($member, $role, $workspace)->where('work_tasks.id', $task)->exists()) {
            throw ValidationException::withMessages(['mention_id' => 'Choose an active staff member who can already view this task.'])->redirectTo($returnUrl);
        }
    }

    private function assertActiveStaff(int $workspace, int $id, string $field, string $returnUrl): void
    {
        $account = User::query()->lockForUpdate()->find($id, ['id', 'status']);
        $roles = $account?->memberships()->where('workspace_id', $workspace)->lockForUpdate()->pluck('role')->all() ?? [];
        if (! $account?->isActive() || array_intersect(array_keys(User::roles()), $roles) === []) {
            throw ValidationException::withMessages([$field => 'Choose an active staff member in this workspace.'])->redirectTo($returnUrl);
        }
    }

    private function taskRules(array $input): array
    {
        return self::DETAILS + [
            'status' => ['required', 'string', Rule::in(array_keys(WorkTaskWorkflow::STARTER_STATES))],
            'priority' => ['nullable', 'string', Rule::in(array_keys(WorkTaskFilters::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'reviewer_id' => ['nullable', 'integer', 'min:1'],
        ] + $this->scheduleRules($input);
    }

    private function scheduleRules(array $input): array
    {
        return [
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

    private function write(User $actor, Closure $action, string $ability = 'create-work', ?int $workspace = null): mixed
    {
        return DB::transaction(function () use ($actor, $action, $ability, $workspace): mixed {
            if ($workspace !== null) {
                // Changes to tasks and their relationships share this lock, including prerequisites across projects.
                $this->requiredRow(DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->select('id'));
            }
            $fresh = User::query()->lockForUpdate()->find($actor->getKey());
            $role = $fresh?->staffRole();
            abort_unless($role !== null && $fresh->isActive() && $fresh->auth_epoch === $actor->auth_epoch
                && Gate::forUser($fresh)->allows($ability), 403, '', self::HEADERS);

            return $action($fresh, $role);
        }, attempts: 3);
    }

    private function submission(Request $request, string $returnUrl, string $context = ''): array
    {
        $input = $this->body($request);
        $validated = $this->validateInput($input, ['submission_id' => ['required', 'string', 'uuid']], $returnUrl);
        unset($input['submission_id']);
        ksort($input);

        return [$input, strtolower($validated['submission_id']), hash('sha256', $context.json_encode($input, JSON_THROW_ON_ERROR))];
    }

    private function body(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->post();
        unset($input['_token']);

        return $input;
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
