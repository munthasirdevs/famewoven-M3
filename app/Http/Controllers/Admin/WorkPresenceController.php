<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\WorkPresence;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class WorkPresenceController extends Controller
{
    public function __construct(private readonly PortalSession $sessions) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->isJson() ? $request->json()->all() : $request->post();
        $data = Validator::make($input, ['interacted' => ['required', 'boolean']])->validate();

        try {
            WorkPresence::checkIn($actor, Workspace::defaultId(), (bool) $data['interacted']);

            return response()->json(['accepted' => true], 200, WorkPresence::HEADERS);
        } catch (QueryException $error) {
            return $this->unavailable($error);
        }
    }

    public function project(Request $request, string $project): JsonResponse
    {
        $actor = $this->actor($request);
        $role = $actor->staffRole();
        abort_unless(in_array($role, [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN, User::ROLE_EDITOR], true), 403, '', WorkPresence::HEADERS);

        try {
            $workspace = Workspace::defaultId();
            $query = DB::table('work_projects')->where(['id' => strtolower($project), 'workspace_id' => $workspace]);
            if ($role === User::ROLE_EDITOR) {
                $query->where('owner_user_id', $actor->getKey());
            }
            $record = $query->first(['id', 'owner_user_id']);
            abort_if($record === null, 404, '', WorkPresence::HEADERS);

            $contacts = WorkPresence::projectContacts($record, $workspace);

            return response()->json(['contacts' => $contacts->items()], 200, WorkPresence::HEADERS + [
                'X-Contacts-Has-More' => $contacts->hasMorePages() ? '1' : '0',
            ]);
        } catch (QueryException $error) {
            return $this->unavailable($error);
        }
    }

    public function settings(Request $request): Response
    {
        $actor = $this->actor($request);
        try {
            return response()->view('admin.work.presence.settings', [
                'portal' => Portal::Admin, 'availabilityChoices' => WorkPresence::AVAILABILITY,
                'availability' => WorkPresence::availability(Workspace::defaultId(), (int) $actor->getKey()),
            ])->withHeaders(WorkPresence::HEADERS);
        } catch (QueryException $error) {
            return $this->unavailable($error);
        }
    }

    public function saveSettings(Request $request): Response
    {
        $actor = $this->actor($request);
        $input = $request->isJson() ? $request->json()->all() : $request->post();
        $destination = route('admin.work.presence.settings');
        try {
            $data = Validator::make($input, [
                'availability' => ['present', 'nullable', 'string', Rule::in(array_keys(WorkPresence::AVAILABILITY))],
            ])->validate();
        } catch (ValidationException $error) {
            throw $error->redirectTo($destination);
        }

        try {
            WorkPresence::setAvailability($actor, Workspace::defaultId(), $data['availability']);

            return redirect()->to($destination, 303, WorkPresence::HEADERS)->with('workStatus', 'Availability saved.');
        } catch (QueryException $error) {
            return $this->unavailable($error);
        }
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->can('view-work')
            && $this->sessions->portal($request) === Portal::Admin, 403, '', WorkPresence::HEADERS);

        return $actor;
    }

    private function unavailable(QueryException $error): JsonResponse
    {
        Log::warning('Work presence unavailable.', ['failure_type' => $error::class]);

        return response()->json(['state' => 'unknown'], 503, WorkPresence::HEADERS);
    }
}
