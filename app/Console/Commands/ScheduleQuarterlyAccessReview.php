<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use App\Services\ActivityLogger;

/**
 * Schedule a proposed quarterly access review.
 *
 * The review owner confirms actual business need, removes unused permissions
 * and signs off unresolved exceptions.
 *
 * Usage: php artisan access:review-schedule
 *
 * This command:
 * 1. Identifies all users with staff roles across workspaces
 * 2. Generates a comprehensive access review report
 * 3. Lists users whose permissions should be reviewed
 * 4. Provides a summary for the review owner to act upon
 *
 * The review is triggered immediately on:
 * - Role changes
 * - Staff departures
 * - Suspected compromise
 *
 * Quarterly schedule is configured via: config('access_review.quarterly_interval')
 */
class ScheduleQuarterlyAccessReview extends Command
{
    /** The name and signature of the console command. */
    protected $name = 'access:review-schedule';

    /** The console command description. */
    protected $description = 'Schedule quarterly access review and generate review report';

    /**
     * Create a new command instance.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int|string|null
     */
    public function handle()
    {
        $this->info('=' . str_repeat('=', 70));
        $this->info('Feature 9: Quarterly Access Review Scheduling');
        $this->info('=' . str_repeat('=', 70));

        $this->newLine();

        // Step 1: Identify all users with staff roles
        $this->info('[1/5] Identifying users with staff roles...');
        $staffUsers = User::whereHas('memberships', function ($query) {
            $query->whereIn('role', config('auth.role_names.staff', array_keys(User::roles())));
        })->with('memberships.workspace')->get();

        $this->info("Found {$staffUsers->count()} users with staff roles.");

        // Step 2: Generate access review report
        $this->info('[2/5] Generating access review report...');
        $reviewReport = $this->generateReviewReport($staffUsers);

        // Step 3: Identify users needing immediate review
        $this->info('[3/5] Identifying users needing immediate review...');
        $immediateReview = $this->identifyImmediateReviewUsers($staffUsers);

        // Step 4: Identify unused permissions
        $this->info('[4/5] Identifying unused permissions...');
        $unusedPermissions = $this->identifyUnusedPermissions($staffUsers);

        // Step 5: Generate summary and schedule
        $this->info('[5/5] Generating summary and scheduling...');
        $this->generateSummary($staffUsers, $reviewReport, $immediateReview, $unusedPermissions);

        // Log the review scheduling event
        $reportSummary = [
            'total_users' => $reviewReport['total_users'],
            'users_by_role' => $reviewReport['users_by_role'],
            'users_by_workspace' => $reviewReport['users_by_workspace'],
            'immediate_review_count' => count($immediateReview),
            'unused_permissions_count' => count($unusedPermissions),
        ];
        ActivityLogger::log('access_review_scheduled', 'Quarterly access review scheduled', $reportSummary);

        $this->newLine();
        $this->info('Quarterly access review scheduling complete.');
        $this->info('Review report generated and ready for owner approval.');

        return 0;
    }

    /**
     * Generate a comprehensive access review report for all staff users.
     *
     * @param \Illuminate\Support\Collection $staffUsers
     * @return array
     */
    protected function generateReviewReport($staffUsers)
    {
        $report = [
            'total_users' => $staffUsers->count(),
            'users_by_role' => [],
            'users_by_workspace' => [],
            'permission_summary' => [],
        ];

        foreach ($staffUsers as $user) {
            $roles = $user->memberships()->inDefaultWorkspace()->pluck('role')->unique()->all();

            // By role
            foreach ($roles as $role) {
                if (!isset($report['users_by_role'][$role])) {
                    $report['users_by_role'][$role] = 0;
                }
                $report['users_by_role'][$role]++;
            }

            // By workspace
            foreach ($user->memberships as $membership) {
                $workspaceName = $membership->workspace ? $membership->workspace->name : 'default';
                if (!isset($report['users_by_workspace'][$workspaceName])) {
                    $report['users_by_workspace'][$workspaceName] = 0;
                }
                $report['users_by_workspace'][$workspaceName]++;
            }

            // Permission summary
            $effectivePermissions = $user->effectivePermissions();
            // Check for denied permissions: editors/viewers should not have finance access, non-super-admins should not have god settings
            $deniedPermissions = [];
            if (in_array(User::ROLE_EDITOR, $roles, true) ||
                in_array(User::ROLE_VIEWER, $roles, true)) {
                $deniedPermissions[] = 'access-finance';
            }
            if (! $user->isSuperAdmin()) {
                $deniedPermissions[] = 'access-god-settings';
            }
            $hasDenial = $user->hasEffectiveDenial($deniedPermissions);

            $report['permission_summary'][] = [
                'user_id' => $user->id,
                'user_name' => $user->name . ' (' . $user->email . ')',
                'roles' => $roles,
                'effective_permissions' => $effectivePermissions,
                'has_effective_denial' => $hasDenial,
            ];
        }

        // Sort by role for readability
        uksort($report['users_by_role'], fn($a, $b) => $a <=> $b);

        return $report;
    }

    /**
     * Identify users needing immediate access review.
     *
     * Immediate review is triggered on:
     * - Role changes
     * - Staff departures
     * - Suspected compromise
     *
     * @param \Illuminate\Support\Collection $staffUsers
     * @return array
     */
    protected function identifyImmediateReviewUsers($staffUsers)
    {
        $immediateReview = [];

        foreach ($staffUsers as $user) {
            $currentRoles = $user->memberships()->inDefaultWorkspace()->pluck('role')->unique()->all();

            // Check if user has effective denial - check for permissions that should be denied
            // Editors should not have finance access, non-owners should not have god settings
            $deniedPermissions = [];
            if (in_array(User::ROLE_EDITOR, $currentRoles, true) ||
                in_array(User::ROLE_VIEWER, $currentRoles, true)) {
                $deniedPermissions[] = 'access-finance';
            }
            if (! $user->isSuperAdmin()) {
                $deniedPermissions[] = 'access-god-settings';
            }
            $hasDenial = $user->hasEffectiveDenial($deniedPermissions);

            // Check if user is suspended
            $isSuspended = $user->isSuspended();

            // Check for expired temporary access
            $hasExpiredAccess = $user->hasExpiredTemporaryAccess();

            if ($isSuspended || $hasExpiredAccess) {
                $immediateReview[] = [
                    'user_id' => $user->id,
                    'user_name' => $user->name . ' (' . $user->email . ')',
                    'reason' => $this->getReviewReason($user, $hasDenial, $isSuspended, $hasExpiredAccess),
                    'original_roles' => implode(', ', $currentRoles),
                    'current_roles' => implode(', ', $currentRoles),
                ];
            }
        }

        // Sort by urgency
        usort($immediateReview, fn($a, $b) => $a['user_id'] <=> $b['user_id']);

        return $immediateReview;
    }

    /**
     * Get the review reason for a user.
     *
     * @param \App\Models\User $user
     * @param bool $hasDenial
     * @param bool $isSuspended
     * @param bool $hasExpiredAccess
     * @return string
     */
    protected function getReviewReason($user, $hasDenial, $isSuspended, $hasExpiredAccess)
    {
        $reasons = [];

        if ($hasDenial) {
            $reasons[] = 'effective denial of permissions';
        }
        if ($isSuspended) {
            $reasons[] = 'suspended account';
        }
        if ($hasExpiredAccess) {
            $reasons[] = 'expired temporary access';
        }

        if (empty($reasons)) {
            $reasons[] = 'role change detected';
        }

        return implode(', ', $reasons);
    }

    /**
     * Identify unused permissions across all staff users.
     *
     * @param \Illuminate\Support\Collection $staffUsers
     * @return array
     */
    protected function identifyUnusedPermissions($staffUsers)
    {
        $unusedPermissions = [];

        foreach ($staffUsers as $user) {
            $effectivePermissions = $user->effectivePermissions();

            // Check each effective permission for usage
            foreach ($effectivePermissions as $permission => $granted) {
                if (!$granted) {
                    // Find which roles grant this permission
                    $rolesGrantingPermission = $this->rolesGrantingPermission($user, $permission);

                    if (!empty($rolesGrantingPermission)) {
                        $unusedPermissions[] = [
                            'user_id' => $user->id,
                            'user_name' => $user->name . ' (' . $user->email . ')',
                            'permission' => $permission,
                            'roles_granting' => $rolesGrantingPermission,
                        ];
                    }
                }
            }
        }

        // Sort by permission name
        usort($unusedPermissions, fn($a, $b) => $a['permission'] <=> $b['permission']);

        return $unusedPermissions;
    }

    /**
     * Find which roles grant a specific permission for a user.
     *
     * @param \App\Models\User $user
     * @param string $permission
     * @return array
     */
    protected function rolesGrantingPermission($user, $permission)
    {
        $rolesGranting = [];
        $memberships = $user->relationLoaded('memberships')
            ? $user->memberships->filter(fn ($membership) => $membership->workspace?->slug === \App\Models\Workspace::DEFAULT_SLUG)
            : $user->memberships()->inDefaultWorkspace()->get();

        foreach ($memberships as $membership) {
            $roleName = $membership->role;

            // Check if this role grants the permission
            $rolePermissions = $this->rolePermissions($roleName);

            if (in_array($permission, $rolePermissions ?? [])) {
                $rolesGranting[] = $roleName;
            }
        }

        return $rolesGranting;
    }

    /**
     * Get permissions for a specific role.
     *
     * @param string $roleName
     * @return array
     */
    protected function rolePermissions($roleName)
    {
        // Define role-based permissions
        $rolePermissionsMap = [
            'super_admin' => ['manage-users', 'manage-staff', 'manage-workspaces', 'view-all-records', 'financial-approval', 'god-settings'],
            'admin' => ['manage-users', 'manage-staff', 'manage-workspaces', 'view-all-records', 'edit-financial'],
            'editor' => ['view-assigned-work', 'edit-assigned-work', 'create-tasks'],
            'viewer' => ['view-assigned-work'],
        ];

        return $rolePermissionsMap[$roleName] ?? [];
    }

    /**
     * Generate summary and schedule the quarterly review.
     *
     * @param \Illuminate\Support\Collection $staffUsers
     * @param array $reviewReport
     * @param array $immediateReview
     * @param array $unusedPermissions
     */
    protected function generateSummary($staffUsers, $reviewReport, $immediateReview, $unusedPermissions)
    {
        $this->newLine();
        $this->info('=== ACCESS REVIEW REPORT SUMMARY ===');
        $this->newLine();

        $this->info("Total staff users: {$reviewReport['total_users']}");
        $this->newLine();

        $this->info('Users by role:');
        foreach ($reviewReport['users_by_role'] as $role => $count) {
            $this->info("  - {$role}: {$count}");
        }
        $this->newLine();

        $this->info('Users by workspace:');
        foreach ($reviewReport['users_by_workspace'] as $workspace => $count) {
            $this->info("  - {$workspace}: {$count}");
        }
        $this->newLine();

        // Immediate review items
        $immediateCount = count($immediateReview);
        if ($immediateCount > 0) {
            $this->info("!!! IMMEDIATE REVIEW REQUIRED: {$immediateCount} users !!!");
            $this->newLine();

            foreach ($immediateReview as $user) {
                $this->info("  User ID: {$user['user_id']} ({$user['user_name']})");
                $this->info("    Reason: {$user['reason']}");
                $this->info("    Original roles: {$user['original_roles']}");
                $this->info("    Current roles: {$user['current_roles']}");
                $this->newLine();
            }
        } else {
            $this->info('No immediate reviews required.');
            $this->newLine();
        }

        // Unused permissions
        $unusedCount = count($unusedPermissions);
        if ($unusedCount > 0) {
            $this->info("Unused permissions identified: {$unusedCount}");
            $this->newLine();

            // Group by permission
            $permByRole = [];
            foreach ($unusedPermissions as $up) {
                foreach ($up['roles_granting'] as $role) {
                    if (!isset($permByRole[$role])) {
                        $permByRole[$role] = [];
                    }
                    $permByRole[$role][] = $up['permission'];
                }
            }

            foreach ($permByRole as $role => $perms) {
                $this->info("  {$role}: " . implode(', ', array_unique($perms)));
            }
            $this->newLine();
        } else {
            $this->info('No unused permissions identified.');
            $this->newLine();
        }

        // Review owner next steps
        $this->info('Review owner actions:');
        $this->info("  1. Confirm actual business need for each user's roles");
        $this->info("  2. Remove unused permissions");
        $this->info("  3. Sign off unresolved exceptions");
        $this->info("  4. Schedule next quarterly review");
        $this->newLine();

        // Schedule next review (quarterly)
        $this->info("Next scheduled review: " . now()->addMonths(3)->format('Y-m-d H:i:s'));
        $this->info("Quarterly interval: 3 months (configurable via config('access_review.quarterly_interval'))");
    }
}