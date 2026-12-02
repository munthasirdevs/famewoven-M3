<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OnboardingRequest;
use App\Models\PortalSessionRecord;
use App\Models\TemporaryAccessGrant;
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

        return back()->with('status', 'Staff invitation sent cleanly (single-use, 7-day validity).');
    }

    public function accessReview(User $user)
    {
        Gate::authorize('manage-general-settings');

        $currentRoles = $user->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(User::roles()))
            ->pluck('role')
            ->all();

        $allRoles = User::roles();
        $accessPreview = $this->calculateAccessPreview($user, $currentRoles, $allRoles);
        $tempGrants = Schema::hasTable('temporary_access_grants')
            ? $user->temporaryAccessGrants()->where('workspace_id', Workspace::defaultId())->latest('id')->limit(10)->get()
            : collect();

        return view('admin.staff.access-review', [
            'user' => $user,
            'currentRoles' => $currentRoles,
            'effectivePermissions' => $user->effectivePermissions(),
            'allRoles' => $allRoles,
            'accessPreview' => $accessPreview,
            'tempGrants' => $tempGrants,
            'activeSessions' => app(\App\Services\PortalSessionRegistry::class)->sessionsForUser($user),
        ]);
    }

    /**
     * Pure in-memory permission delta calculation — never mutates user memberships.
     */
    protected function calculateAccessPreview(User $user, array $currentRoles, array $allRoles): array
    {
        $preview = [];

        foreach ($allRoles as $role => $displayName) {
            if (in_array($role, $currentRoles, true)) {
                continue;
            }

            $perms = $user->effectivePermissionsFor([$role]);
            $sections = [];
            if (! empty($perms['view-work'])) {
                $sections[] = 'Work Projects & Tasks';
            }
            if (! empty($perms['manage-users'])) {
                $sections[] = 'Users & Staff Governance';
            }
            if (! empty($perms['manage-general-settings'])) {
                $sections[] = 'Workspace General Settings';
            }
            if (! empty($perms['access-finance'])) {
                $sections[] = 'Invoices & Finance Exports';
            }
            if (! empty($perms['access-god-settings'])) {
                $sections[] = 'God Settings Control Plane';
            }

            $preview[] = [
                'role' => $role,
                'displayName' => $displayName,
                'sections' => $sections,
                'canAccessFinance' => ! empty($perms['access-finance']),
                'canAccessGodSettings' => ! empty($perms['access-god-settings']),
            ];
        }

        return $preview;
    }

    public function applyRoleChanges(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'in:'.implode(',', array_keys(User::roles()))],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $newRoles = array_values(array_unique($validated['roles']));

        // Authority boundary & anti-self-escalation checks
        if (! $actor->isSuperAdmin()) {
            if (in_array(User::ROLE_SUPER_ADMIN, $newRoles, true) || in_array(User::ROLE_ADMIN, $newRoles, true)) {
                abort(403, 'You are not authorized to assign Administrator or Super Admin roles.');
            }
            if ((int) $actor->getKey() === (int) $user->getKey()) {
                abort(403, 'You cannot escalate or alter your own role ceiling.');
            }
        }

        if ($user->isDesignatedOwner() && ! in_array(User::ROLE_SUPER_ADMIN, $newRoles, true) && User::designatedOwnersCount() <= 1) {
            abort(409, 'Cannot demote or remove the last active designated owner.');
        }

        $previousRoles = $user->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(User::roles()))
            ->pluck('role')
            ->all();

        DB::transaction(function () use ($user, $newRoles): void {
            $user->removeStaffRoles();
            foreach ($newRoles as $role) {
                $user->grantWorkspaceRole($role);
            }
        });

        ActivityLogger::log('staff.role.changed', "Updated staff roles for {$user->email}.", [
            'target_user_id' => $user->id,
            'previous_roles' => $previousRoles,
            'new_roles' => $newRoles,
            'reason' => $validated['reason'],
        ], $actor);

        return back()->with('status', 'Role changes applied cleanly.');
    }

    public function grantTemporaryAccess(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.User::ROLE_EDITOR.','.User::ROLE_VIEWER.','.User::ROLE_ADMIN],
            'expires_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        if (! $actor->isSuperAdmin() && $validated['role'] === User::ROLE_ADMIN) {
            abort(403, 'Only Super Admin may grant temporary Admin access.');
        }

        $wsId = Workspace::defaultId();
        $expiresAt = now()->addHours((int) $validated['expires_hours']);

        DB::transaction(function () use ($wsId, $user, $actor, $validated, $expiresAt): void {
            TemporaryAccessGrant::query()->create([
                'workspace_id' => $wsId,
                'user_id' => $user->id,
                'role' => $validated['role'],
                'granted_by' => $actor->id,
                'reason' => $validated['reason'],
                'expires_at' => $expiresAt,
            ]);
            $user->grantWorkspaceRole($validated['role']);
        });

        ActivityLogger::log('staff.temporary_access.granted', "Granted temporary {$validated['role']} access to {$user->email} until {$expiresAt->toIso8601String()}.", [
            'target_user_id' => $user->id,
            'role' => $validated['role'],
            'expires_at' => $expiresAt->toIso8601String(),
            'reason' => $validated['reason'],
        ], $actor);

        return back()->with('status', 'Temporary time-limited access granted.');
    }

    public function revoke(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        if ($user->isDesignatedOwner() && User::designatedOwnersCount() <= 1) {
            abort(409, 'Cannot revoke the last active designated owner.');
        }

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
        if ($user->isDesignatedOwner() && User::designatedOwnersCount() <= 1) {
            abort(409, 'Cannot suspend the last active designated owner.');
        }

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

        ActivityLogger::log('staff.suspended', "Suspended staff account {$user->email} cleanly.", [
            'target_user_id' => $user->id,
            'successor_id' => $successor?->id,
            'reason' => $validated['reason'],
        ], $request->user());

        return back()->with('status', 'Staff account suspended, sessions ended, and open work reassigned cleanly.');
    }

    public function restore(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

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
        if (! $actor->isSuperAdmin() && $user->isSuperAdmin()) {
            abort(403, 'Only Super Admin may terminate a Super Admin session.');
        }

        if (! $registry->revokeForUserByAdmin($user, $sessionRecord, $actor)) {
            abort(404);
        }

        return back()->with('status', 'Active session terminated immediately.');
    }

    public function terminateAllSessions(User $user, Request $request)
    {
        Gate::authorize('manage-general-settings');

        $actor = $request->user();
        if (! $actor->isSuperAdmin() && $user->isSuperAdmin()) {
            abort(403, 'Only Super Admin may terminate Super Admin sessions.');
        }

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
                ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN]))
            ->orderByDesc('is_designated_owner')
            ->first();
    }
}
