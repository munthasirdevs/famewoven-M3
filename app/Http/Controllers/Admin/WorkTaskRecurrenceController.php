<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\WorkTaskRecurrences;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class WorkTaskRecurrenceController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    private const SETTINGS = ['frequency', 'timezone', 'next_local_date', 'local_time'];

    public function __construct(private readonly PortalSession $sessions) {}

    public function store(Request $request, string $task): Response
    {
        return $this->change($request, $task, stopping: false);
    }

    public function stop(Request $request, string $task): Response
    {
        return $this->change($request, $task, stopping: true);
    }

    private function change(Request $request, string $task, bool $stopping): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        $task = strtolower($task);
        $returnUrl = route('admin.work.tasks.show', ['task' => $task]);
        $input = $request->isJson() ? $request->json()->all() : $request->post();

        try {
            $status = DB::transaction(function () use ($actor, $task, $input, $stopping): string {
                $current = $this->lockTemplate($actor, $task);
                $rules = ['rule_revision' => ['bail', 'required', static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                        $fail('Use the current recurrence revision.');
                    }
                }, 'integer', $stopping ? 'min:1' : 'min:0', 'max:4294967295']];
                if (! $stopping) {
                    $rules += [
                        'frequency' => ['required', 'string', Rule::in(array_keys(WorkTaskRecurrences::FREQUENCIES))],
                        'timezone' => ['required', 'string', 'max:64', 'timezone:all'],
                        'next_local_date' => ['required', 'string', 'date_format:Y-m-d'],
                        'local_time' => ['required', 'string', 'date_format:H:i'],
                    ];
                }
                $data = Validator::make($input, $rules)->validate();
                $query = DB::table('work_task_recurrences')->where('template_task_id', $task);
                $rule = (clone $query)->lockForUpdate()->first();
                $revision = (int) $data['rule_revision'];
                abort_if($stopping && $rule === null, 404, '', self::HEADERS);
                abort_unless((int) ($rule?->revision ?? 0) === $revision, 409, 'This recurrence changed. Reload the task before trying again.', self::HEADERS);

                return $stopping ? $this->stopRule($query, $rule, $revision)
                    : $this->storeRule($query, $rule, $task, (int) $current->getKey(), $revision, Arr::only($data, self::SETTINGS));
            }, attempts: 3);
        } catch (ValidationException $error) {
            if ($request->expectsJson() || $request->isJson()) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, self::HEADERS);
            }

            $old = array_filter(Arr::only($input, [...self::SETTINGS, 'rule_revision']), static fn ($value): bool => is_int($value)
                || (is_string($value) && mb_strlen($value) <= 64));

            return redirect()->to($returnUrl, 302, self::HEADERS)->withErrors($error->errors())->withInput($old);
        } catch (QueryException $error) {
            Log::warning('Work task recurrence unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() || $request->isJson()
                ? response()->json(['message' => 'Work is temporarily unavailable.'], 503, self::HEADERS)
                : response()->view('admin.work.unavailable', ['portal' => Portal::Admin], 503, self::HEADERS);
        }

        return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', $status);
    }

    private function lockTemplate(User $actor, string $task): User
    {
        $workspace = Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->value('id');
        abort_if($workspace === null, 404, '', self::HEADERS);
        $current = User::query()->lockForUpdate()->find($actor->getKey());
        $role = $current?->staffRole();
        abort_unless($role !== null && $current->isActive() && $current->auth_epoch === $actor->auth_epoch
            && Gate::forUser($current)->allows('create-work'), 403, '', self::HEADERS);

        $administrator = in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true);
        $projects = DB::table('work_projects')->where('workspace_id', $workspace)
            ->when(! $administrator, fn (Builder $scope) => $scope->where('owner_user_id', $current->getKey()));
        $projectId = DB::table('work_tasks')->where('id', $task)->whereIn('project_id', (clone $projects)->select('id'))->value('project_id');
        abort_if($projectId === null, 404, '', self::HEADERS);
        $project = $projects->where('id', $projectId)->lockForUpdate()->first(['id', 'archived_at']);
        abort_if($project === null, 404, '', self::HEADERS);
        abort_if($project->archived_at !== null, 409, 'Restore this project before changing task recurrence.', self::HEADERS);
        $template = DB::table('work_tasks')->where('id', $task)->where('project_id', $project->id)->lockForUpdate()->first(['id']);
        abort_if($template === null, 404, '', self::HEADERS);

        return $current;
    }

    private function storeRule(Builder $query, ?stdClass $rule, string $task, int $actor, int $revision, array $settings): string
    {
        if ($rule !== null && $rule->disabled_at === null) {
            foreach ($settings as $field => $value) {
                abort_if($rule->{$field} !== $value, 409, 'Stop the current recurrence before changing its schedule.', self::HEADERS);
            }

            return 'Task recurrence is unchanged.';
        }

        $next = WorkTaskRecurrences::occurrence($settings['next_local_date'], $settings['local_time'], $settings['timezone']);
        if ($next === null) {
            throw ValidationException::withMessages(['local_time' => 'Choose a local time that occurs on the selected date.']);
        }
        $now = Date::now('UTC')->toImmutable();
        if ($next < $now || $next->year > 9999) {
            throw ValidationException::withMessages(['next_local_date' => 'Choose a supported date and time that has not passed.']);
        }

        $fields = $settings + [
            'created_by' => $actor, 'next_at' => $next->toDateTimeString(), 'disabled_at' => null, 'hold_reason' => null,
            'updated_at' => $now->toDateTimeString(),
        ];
        if ($rule === null) {
            $query->insert($fields + [
                'id' => (string) Str::uuid(), 'template_task_id' => $task, 'revision' => 1, 'created_at' => $now->toDateTimeString(),
            ]);
        } else {
            $this->updateRule($query, $rule, $revision, $fields);
        }

        return 'Task recurrence scheduled.';
    }

    private function stopRule(Builder $query, stdClass $rule, int $revision): string
    {
        if ($rule->disabled_at !== null && $rule->hold_reason === null) {
            return 'Task recurrence is unchanged.';
        }

        $at = Date::now('UTC')->toDateTimeString();
        $this->updateRule($query, $rule, $revision, ['disabled_at' => $at, 'updated_at' => $at, 'hold_reason' => null]);

        return 'Task recurrence stopped.';
    }

    private function updateRule(Builder $query, stdClass $rule, int $revision, array $fields): void
    {
        abort_unless($revision < 4294967295, 409, 'This recurrence cannot accept another revision.', self::HEADERS);
        $saved = $query->where('id', $rule->id)->where('revision', $revision)->update($fields + ['revision' => $revision + 1]);
        abort_unless($saved === 1, 409, 'This recurrence changed. Reload the task before trying again.', self::HEADERS);
    }
}
