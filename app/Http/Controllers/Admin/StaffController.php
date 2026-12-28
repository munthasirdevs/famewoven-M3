<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OnboardingRequest;
use App\Models\PortalSessionRecord;
use App\Support\PageAccess;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\OnboardingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StaffController extends Controller
{
    public function __construct(
        private readonly OnboardingService $onboarding
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('manage-general-settings');

        $query = User::staff()->with('memberships');

        if ($request->filled('role')) {
            $roleFilter = (string) $request->query('role');
            $query->whereHas('memberships', fn ($q) => $q->inDefaultWorkspace()->where('role', $roleFilter));
        }

        if ($request->filled('state')) {
            $query->where('status', (string) $request->query('state'));
        }

        if ($request->query('pending_review') === 'yes') {
            $query->whereIn('status', [AccountStatus::Invited->value, AccountStatus::AwaitingVerification->value]);
        }

        $users = $query->latest('last_login_at')->paginate(20)->withQueryString();

        return view('admin.staff.index', [
            'users' => $users,
            'filters' => $request->only(['role', 'state', 'pending_review']),
            'roles' => User::roles(),
            'recentAudit' => ActivityLog::query()
                ->whereIn('event', ['staff.role.changed', 'staff.revoked', 'staff.suspended', 'staff.restored', 'staff.temporary_access.granted', 'staff.temporary_access.expired'])
                ->latest('created_at')
                ->limit(15)
                ->get(),
        ]);
    }

    public function invite()
    {
        Gate::authorize('manage-general-settings');

        return view('admin.staff.invite', [
            'roles' => User::roles(),
        ]);
    }

    public function storeInvite(Request $request)
    {
        Gate::authorize('manage-general-settings');

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', 'in:'.implode(',', array_keys(User::roles()))],
        ]);

        $issuer = $request->user();
        abort_unless($this->onboarding->mayInviteStaff($issuer, $validated['role']), 403);

        $invite = $this->onboarding->inviteStaff($issuer, $validated['email'], $validated['name'], $validated['role']);
        ActivityLogger::log('staff.invited', "Issued single-use 7-day invitation for {$validated['email']} ({$validated['role']}).", [
            'target_email' => $validated['email'],
            'role' => $validated['role'],
        ], $issuer);

        return $invite
            ? back()->with('status', 'Invitation sent. The link expires in seven days.')
            : back()->with('error', 'Invitation saved. Email delivery failed. Check your mail configuration.');
    }

    public function accessReview(User $user)
    {
        Gate::authorize('manage-general-settings');

        $currentRoles = $user->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(User::roles()))
            ->pluck('role')
            ->all();

        abort_if($currentRoles === [], 404);

        return view('admin.staff.access-review', [
            'user' => $user,
            'currentRoles' => $currentRoles,
            'allRoles' => User::roles(),
            'options' => PageAccess::staffOptions(),
            'activeSessions' => app(\App\Services\PortalSessionRegistry::class)->sessionsForUser($user),
        ]);
    }

    public function updatePages(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');
        $data = $request->validate([
            'staff_title' => ['nullable', 'string', 'max:80'],
            'pages' => ['sometimes', 'array'],
            'pages.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(array_keys(PageAccess::staffOptions()))],
        ]);
        DB::transaction(function () use ($user, $data, $request): void {
            $staff = User::staff()->lockForUpdate()->findOrFail($user->id);
            abort_unless($staff->staffRole() === User::ROLE_STAFF, 403);
            $pages = array_values($data['pages'] ?? []);
            $staff->forceFill(['staff_title' => $data['staff_title'] ?? null, 'staff_pages' => $pages])->save();
            ActivityLogger::log('staff.pages.changed', 'Updated staff page access.', [
                'target_user_id' => $staff->id, 'pages' => $pages,
            ], $request->user());
        });

        return back()->with('status', 'Staff access saved.');
    }

    public function applyRoleChanges(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        $validated = $request->validate([
            'roles' => ['required', 'array', 'size:1'],
            'roles.*' => ['string', 'in:'.implode(',', array_keys(User::roles()))],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $newRoles = array_values(array_unique($validated['roles']));

        $this->assertEditable($user, $actor);

        $previousRoles = $user->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(User::roles()))
            ->pluck('role')
            ->all();

        DB::transaction(function () use ($user, $newRoles): void {
            $user->replaceStaffRole($newRoles[0]);
            $user->forceFill(['role' => $newRoles[0]])->save();
        });

        ActivityLogger::log('staff.role.changed', "Updated staff roles for {$user->email}.", [
            'target_user_id' => $user->id,
            'previous_roles' => $previousRoles,
            'new_roles' => $newRoles,
            'reason' => $validated['reason'],
        ], $actor);

        return back()->with('status', 'Role changes applied.');
    }

    private function assertEditable(User $user, User $actor): void
    {
        abort_unless($user->staffRole() !== null, 404);
        abort_if($actor->is($user) && User::activeAdministrators()->count() === 1, 409, 'The workspace needs an active administrator.');
        abort_if($actor->is($user), 403, 'You cannot change your own administrator access.');
    }

    public function revoke(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->assertEditable($user, $request->user());

        $previousRoles = $user->memberships()->inDefaultWorkspace()->pluck('role')->all();
        $user->removeStaffRoles();
        $this->invalidateUserSessions($user);

        ActivityLogger::log('staff.revoked', "Revoked staff access for {$user->email}.", [
            'target_user_id' => $user->id,
            'previous_roles' => $previousRoles,
            'reason' => $validated['reason'],
        ], $request->user());

        return back()->with('status', 'Staff access revoked and active sessions ended immediately.');
    }

    public function suspend(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->assertEditable($user, $request->user());

        $wsId = Workspace::defaultId();
        $successor = $this->findSuccessor($user, $wsId);

        DB::transaction(function () use ($user, $successor, $wsId): void {
            // 1. Invalidate sessions immediately
            $this->invalidateUserSessions($user);

            // 2. Cancel open pending onboarding invitations belonging to user email if not yet completed
            OnboardingRequest::query()
                ->where('workspace_id', $wsId)
                ->where('email', $user->email)
                ->where('status', 'pending')
                ->update(['status' => 'denied', 'updated_at' => now()]);

            // 3. Hand over active Work ownership/assignments to authorized successor while leaving history/invoices untouched
            if ($successor !== null) {
                if (Schema::hasTable('work_projects')) {
                    DB::table('work_projects')
                        ->where('workspace_id', $wsId)
                        ->where('owner_user_id', $user->id)
                        ->whereNull('archived_at')
                        ->update(['owner_user_id' => $successor->id, 'updated_at' => now()]);
                }
                if (Schema::hasTable('work_tasks')) {
                    DB::table('work_tasks')
                        ->where('assignee_user_id', $user->id)
                        ->whereNotIn('status', ['done', 'cancelled'])
                        ->update(['assignee_user_id' => $successor->id, 'updated_at' => now()]);
                }
            }

            // 4. Mark account suspended (invoices, financial ledger, and completed tasks stay preserved)
            $user->status = AccountStatus::Suspended->value;
            $user->auth_epoch = Str::random(48);
            $user->save();
        });

        ActivityLogger::log('staff.suspended', "Suspended staff account {$user->email}.", [
            'target_user_id' => $user->id,
            'successor_id' => $successor?->id,
            'reason' => $validated['reason'],
        ], $request->user());

        return back()->with('status', 'Staff account suspended, sessions ended, and open work reassigned.');
    }

    public function restore(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $this->assertEditable($user, $request->user());
        $user->status = AccountStatus::Active->value;
        $user->save();

        ActivityLogger::log('staff.restored', "Restored suspended staff account {$user->email}.", [
            'target_user_id' => $user->id,
        ], $request->user());

        return back()->with('status', 'Staff account restored.');
    }

    public function terminateSession(User $user, string $sessionRecord, Request $request, \App\Services\PortalSessionRegistry $registry)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        abort_if($user->staffRole() === null, 404);

        if (! $registry->revokeForUserByAdmin($user, $sessionRecord, $actor)) {
            abort(404);
        }

        return back()->with('status', 'Active session terminated immediately.');
    }

    public function terminateAllSessions(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        abort_if($user->staffRole() === null, 404);

        $this->invalidateUserSessions($user);

        ActivityLogger::log(
            'staff.sessions.terminated_all',
            "Administrator {$actor->email} terminated all active sessions for {$user->email}.",
            ['target_user_id' => $user->getKey()],
            $actor
        );

        return back()->with('status', 'All active sessions terminated immediately.');
    }

    protected function invalidateUserSessions(User $user): void
    {
        PortalSessionRecord::query()->where('user_id', $user->id)->delete();
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        $user->forceFill(['auth_epoch' => Str::random(48)])->save();
    }

    protected function findSuccessor(User $excluding, int $wsId): ?User
    {
        return User::query()
            ->where('id', '!=', $excluding->id)
            ->where('status', AccountStatus::Active->value)
            ->whereHas('memberships', fn ($q) => $q
                ->where('workspace_id', $wsId)
                ->where('role', User::ROLE_ADMIN))
            ->orderBy('id')
            ->first();
    }
}
