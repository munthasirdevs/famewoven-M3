<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        $users = User::staff()->latest()->paginate(20);
        $roles = User::roles();

        return view('admin.users.index', compact('users', 'roles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'role' => ['required', Rule::in(array_keys(User::roles()))],
            'password' => ['required', Password::min(8)],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'role' => $validated['role'],
                'status' => AccountStatus::Active->value,
                'password' => Hash::make($validated['password']),
            ]);

            ActivityLogger::log(
                'admin.user_created',
                "Created staff user {$user->name} ({$user->email}) with role {$validated['role']}",
                ['id' => $user->id, 'role' => $validated['role']]
            );

            return $user;
        });

        return back()->with('success', "Staff account for {$user->name} created successfully.");
    }

    public function update(Request $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            $staff = User::staff()->lockForUpdate()->findOrFail($user->getKey());
            $validated = $request->validate([
                'name' => 'sometimes|string|max:255',
                'role' => ['required', Rule::in(array_keys(User::roles()))],
                'status' => ['required', Rule::enum(AccountStatus::class)],
            ]);
            $requestedStatus = AccountStatus::from($validated['status']);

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
            $staff = User::staff()->lockForUpdate()->findOrFail($user->getKey());
            if ($staff->id === Auth::id()) {
                return back()->with('error', 'You cannot delete your own administrative account.');
            }

            $staff->memberships()->inDefaultWorkspace()->whereIn('role', array_keys(User::roles()))->delete();
            if ($staff->memberships()->exists()) {
                ActivityLogger::log('admin.staff_access_revoked', "Removed staff access for {$staff->name}", ['id' => $staff->id]);

                return back()->with('success', "Staff access for {$staff->name} has been removed.");
            }

            $staff->delete();
            ActivityLogger::log('admin.user_deleted', "Deleted user {$staff->name} ({$staff->email})");

            return back()->with('success', "User {$staff->name} has been removed.");
        });
    }
}
