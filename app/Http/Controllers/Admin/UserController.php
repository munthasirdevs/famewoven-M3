<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\OnboardingService;
use App\Support\DashboardDateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request, OnboardingService $onboarding)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $activeOnly = $request->query('status') === AccountStatus::Active->value;
        $users = User::staff()
            ->with('memberships')
            ->when($activeOnly, fn ($query) => $query->where('status', AccountStatus::Active->value))
            ->latest()->orderByDesc('id')->paginate(20)
            ->appends([
                ...($activeOnly ? ['status' => AccountStatus::Active->value] : []),
                ...($dashboardDateRange?->destinationParameters() ?? []),
            ]);
        $roles = User::roles();
        $invitationRoles = array_filter(
            $roles,
            fn (string $role): bool => $onboarding->mayInviteStaff(Auth::user(), $role),
            ARRAY_FILTER_USE_KEY,
        );

        if (! \App\Support\PageAccess::visible('admin.users.store')) {
            $invitationRoles = [];
        }

        return view('admin.users.index', compact('users', 'roles', 'invitationRoles', 'activeOnly', 'dashboardDateRange'));
    }

    public function store(Request $request, OnboardingService $onboarding)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'role' => ['required', Rule::in(array_keys(User::roles()))],
        ]);

        $sent = $onboarding->inviteStaff($request->user(), $validated['email'], $validated['name'], $validated['role']);

        return $sent
            ? back()->with('success', 'Invitation sent. Staff access starts after email verification.')
            : back()->with('error', 'Invitation saved. Email delivery failed. Check the mail configuration and send it again.');
    }

    public function update(Request $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            $this->lockWorkspace();
            $staff = User::staff()->lockForUpdate()->findOrFail($user->getKey());
            $validated = $request->validate([
                'name' => 'sometimes|string|max:255',
                'role' => ['required', Rule::in(array_keys(User::roles()))],
                'status' => ['required', Rule::enum(AccountStatus::class)],
            ]);
            $requestedStatus = AccountStatus::from($validated['status']);
            $this->authorizeStaffChange($staff, $validated['role']);

            if ($staff->id === Auth::id() && $requestedStatus === AccountStatus::Suspended) {
                return back()->with('error', 'You cannot suspend your own active administrative session.');
            }

            $allowedStatuses = $staff->accountStatus()?->staffOptions() ?? [];

            if (! in_array($requestedStatus, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'status' => 'This account status cannot be changed from the staff directory.',
                ]);
            }

            $oldRole = $staff->staffRole();
            $oldStatus = $staff->status;
            $role = $validated['role'];
            if ($role !== User::ROLE_ADMIN || $requestedStatus !== AccountStatus::Active) {
                $this->preserveAdministratorAccess($staff);
            }
            $staff->replaceStaffRole($role);
            $staff->update($validated);

            ActivityLogger::log(
                'admin.user_updated',
                "Updated user {$staff->name}: role ({$oldRole} -> {$role}), status ({$oldStatus} -> {$staff->status})",
                ['id' => $staff->id, 'role' => $role, 'status' => $staff->status]
            );

            return back()->with('success', "Account {$staff->name} updated successfully.");
        });
    }

    public function destroy(User $user)
    {
        return DB::transaction(function () use ($user) {
            $this->lockWorkspace();
            $staff = User::staff()->lockForUpdate()->findOrFail($user->getKey());
            $this->authorizeStaffChange($staff);
            if ($staff->id === Auth::id()) {
                return back()->with('error', 'You cannot delete your own administrative account.');
            }

            $this->preserveAdministratorAccess($staff);
            $staff->removeStaffRoles();
            if ($staff->memberships()->exists()) {
                ActivityLogger::log('admin.staff_access_revoked', "Removed staff access for {$staff->name}", ['id' => $staff->id]);

                return back()->with('success', "Staff access for {$staff->name} has been removed.");
            }

            $staff->delete();
            ActivityLogger::log('admin.user_deleted', "Deleted user {$staff->name} ({$staff->email})");

            return back()->with('success', "User {$staff->name} has been removed.");
        });
    }

    private function authorizeStaffChange(User $staff, ?string $newRole = null): void
    {
        $actor = Auth::user()->fresh();
        abort_unless($actor?->isActive() && $actor->isAdmin(), 403);

        if ($staff->is($actor) && $newRole !== null && $newRole !== User::ROLE_ADMIN) {
            throw ValidationException::withMessages(['role' => 'You cannot demote yourself.']);
        }
    }

    private function lockWorkspace(): void
    {
        Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->firstOrFail();
    }

    private function preserveAdministratorAccess(User $staff): void
    {
        if (! $staff->isActive() || ! $staff->isAdmin()) {
            return;
        }

        $otherAdministratorExists = User::query()->whereKeyNot($staff->getKey())
            ->where('status', AccountStatus::Active->value)
            ->whereHas('memberships', fn ($membership) => $membership->inDefaultWorkspace()->where('role', User::ROLE_ADMIN))
            ->exists();
        if (! $otherAdministratorExists) {
            throw ValidationException::withMessages(['role' => 'The workspace must retain an active administrator.']);
        }
    }
}
