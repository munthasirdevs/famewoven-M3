<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\WorkProjectLifecycle;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class WorkProjectLifecycleController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public function __construct(private readonly PortalSession $sessions) {}

    public function update(Request $request, string $project): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        $project = strtolower($project);
        $returnUrl = route('admin.work.projects.show', ['project' => $project]);
        $input = $request->isJson() ? $request->json()->all() : $request->post();

        try {
            $status = DB::transaction(function () use ($actor, $project, $input): string {
                $workspace = Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->value('id');
                abort_if($workspace === null, 404, '', self::HEADERS);

                $current = User::query()->lockForUpdate()->find($actor->getKey());
                $role = $current?->staffRole();
                abort_unless($role !== null && $current->isActive() && $current->auth_epoch === $actor->auth_epoch
                    && Gate::forUser($current)->allows('create-work'), 403, '', self::HEADERS);

                $administrator = in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true);
                $record = DB::table('work_projects')->where('workspace_id', $workspace)->where('id', $project)
                    ->when(! $administrator, fn (Builder $scope) => $scope->where('owner_user_id', $current->getKey()))
                    ->lockForUpdate()->first(['id', 'revision', 'archived_at', 'paused_at']);
                abort_if($record === null, 404, '', self::HEADERS);

                $data = Validator::make($input, [
                    'action' => ['required', 'string', Rule::in(WorkProjectLifecycle::ACTIONS)],
                    'revision' => ['bail', 'required', static function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                            $fail('Use the current project revision.');
                        }
                    }, 'integer', 'min:1', 'max:4294967295'],
                    'reason' => ['required', 'string', 'max:1000'],
                ])->validate();

                $changed = WorkProjectLifecycle::change($record, $data['action'], (int) $data['revision'], (int) $current->getKey(), $data['reason']);

                return match (true) {
                    ! $changed => 'Project state is unchanged.',
                    $data['action'] === 'archive' => 'Project archived.',
                    $data['action'] === 'restore' => 'Project restored.',
                    $data['action'] === 'pause' => 'Project paused.',
                    default => 'Project resumed.',
                };
            }, attempts: 3);
        } catch (ValidationException $error) {
            if ($request->expectsJson() || $request->isJson()) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, self::HEADERS);
            }

            $old = array_filter(Arr::only($input, ['action', 'revision', 'reason']), static fn ($value): bool => is_int($value)
                || (is_string($value) && mb_strlen($value) <= 1000));

            return redirect()->to($returnUrl, 302, self::HEADERS)->withErrors($error->errors())->withInput($old);
        } catch (QueryException $error) {
            Log::warning('Work project lifecycle unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() || $request->isJson()
                ? response()->json(['message' => 'Work is temporarily unavailable.'], 503, self::HEADERS)
                : response()->view('admin.work.unavailable', ['portal' => Portal::Admin], 503, self::HEADERS);
        }

        return redirect()->to($returnUrl, 303, self::HEADERS)->with('workStatus', $status);
    }

    public function purge(Request $request, string $project): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        $project = strtolower($project);
        $returnUrl = route('admin.work.projects.show', ['project' => $project]);
        $input = $request->isJson() ? $request->json()->all() : $request->post();

        try {
            DB::transaction(function () use ($actor, $project, $input): void {
                $workspace = Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->value('id');
                abort_if($workspace === null, 404, '', self::HEADERS);

                $current = User::query()->lockForUpdate()->find($actor->getKey());
                $role = $current?->staffRole();
                $administrator = in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true);
                abort_unless($administrator && $current->isActive() && $current->auth_epoch === $actor->auth_epoch, 403, '', self::HEADERS);

                $record = DB::table('work_projects')->where('workspace_id', $workspace)->where('id', $project)
                    ->lockForUpdate()->first(['id', 'revision', 'archived_at', 'paused_at']);
                abort_if($record === null, 404, '', self::HEADERS);

                $data = Validator::make($input, [
                    'revision' => ['bail', 'required', 'integer', 'min:1', 'max:4294967295'],
                    'reason' => ['required', 'string', 'max:1000'],
                ])->validate();

                $retentionDays = WorkProjectLifecycle::retentionDays((int) $workspace);
                WorkProjectLifecycle::purge($record, (int) $data['revision'], (int) $current->getKey(), $data['reason'], $retentionDays);
            }, attempts: 3);
        } catch (ValidationException $error) {
            if ($request->expectsJson() || $request->isJson()) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, self::HEADERS);
            }

            return redirect()->to($returnUrl, 302, self::HEADERS)->withErrors($error->errors());
        } catch (QueryException $error) {
            Log::warning('Work project purge unavailable.', ['failure_type' => $error::class]);

            return $request->expectsJson() || $request->isJson()
                ? response()->json(['message' => 'Work is temporarily unavailable.'], 503, self::HEADERS)
                : response()->view('admin.work.unavailable', ['portal' => Portal::Admin], 503, self::HEADERS);
        }

        if ($request->expectsJson() || $request->isJson()) {
            return response()->json(['status' => 'purged'], 200, self::HEADERS);
        }

        return redirect()->route('admin.work.index', ['project_state' => 'archived'], 303, self::HEADERS)
            ->with('workStatus', 'Expired archived project permanently deleted.');
    }
}
