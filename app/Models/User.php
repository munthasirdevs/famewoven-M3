<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use Closure;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'auth_epoch',
        'google_subject_hash',
        'authenticator_secret',
        'authenticator_last_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'authenticator_secret' => 'encrypted',
            'authenticator_last_step' => 'integer',
            'is_designated_owner' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty(['password', 'email', 'email_verified_at', 'status']) && ! $user->isDirty('auth_epoch')) {
                $user->auth_epoch = Str::random(48);
            }
        });

        static::created(function (User $user): void {
            // Legacy provisioning sets an explicit role. The SQL default grants no access.
            $role = $user->getAttributes()['role'] ?? null;
            if ($role !== null && collect(Portal::cases())->contains(fn (Portal $portal) => in_array($role, $portal->roles(), true))) {
                $user->grantWorkspaceRole($role);
            }
        });
    }

    /**
     * Role definitions
     */
    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_VIEWER = 'viewer';

    public static function roles(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_EDITOR => 'Editor',
            self::ROLE_VIEWER => 'Viewer',
        ];
    }

    /**
     * Check if user has specific role or one of given roles.
     */
    public function hasRole(string|array $roles): bool
    {
        return $this->memberships()->inDefaultWorkspace()->whereIn('role', (array) $roles)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN);
    }

    public function isDesignatedOwner(): bool
    {
        return $this->isActive()
            && $this->isSuperAdmin()
            && (bool) ($this->getAttribute('is_designated_owner') ?? false);
    }

    public static function designatedOwnersCount(): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'is_designated_owner')) {
            return 0;
        }

        return static::query()
            ->where('status', AccountStatus::Active->value)
            ->where('is_designated_owner', true)
            ->whereHas('memberships', fn (Builder $query) => $query
                ->inDefaultWorkspace()
                ->where('role', self::ROLE_SUPER_ADMIN))
            ->count();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole([self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN]);
    }

    public function isEditor(): bool
    {
        return $this->hasRole(self::ROLE_EDITOR);
    }

    public function isViewer(): bool
    {
        return $this->hasRole(self::ROLE_VIEWER);
    }

    public function canManageUsers(): bool
    {
        return $this->isAdmin();
    }

    public function requiresMultiFactor(): bool
    {
        return $this->isAdmin() || Gate::forUser($this)->any(['access-finance', 'access-god-settings']);
    }

    public function canManageSubmissions(): bool
    {
        return $this->hasRole([self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_EDITOR]);
    }

    /**
     * Calculate effective permissions combining all user roles.
     *
     * Defines how multiple roles combine, shows the resulting permissions,
     * and prevents ambiguous mixtures that accidentally grant financial
     * approval or system ownership.
     */
    public function effectivePermissions(): array
    {
        $roles = $this->memberships()->inDefaultWorkspace()->pluck('role')->all();

        return $this->effectivePermissionsFor($roles);
    }

    /**
     * Compute effective permissions in-memory for any candidate list of roles without mutating state.
     *
     * @param  list<string>  $roles
     * @return array<string, bool>
     */
    public function effectivePermissionsFor(array $roles): array
    {
        $permissions = [];
        foreach ($roles as $role) {
            $this->addRolePermissions((string) $role, $permissions);
        }

        return $this->validatePermissionCombination($roles, $permissions);
    }

    /**
     * Add permissions for a specific role.
     */
    protected function addRolePermissions(string $role, array &$permissions): void
    {
        $rolePermissions = match ($role) {
            self::ROLE_SUPER_ADMIN => [
                'view-all-records' => true,
                'manage-users' => true,
                'manage-general-settings' => true,
                'view-work' => true,
                'create-work' => true,
                'access-finance' => true,
                'manage-integrations' => true,
            ],
            self::ROLE_ADMIN => [
                'view-all-records' => true,
                'manage-users' => true,
                'manage-general-settings' => true,
                'view-work' => true,
                'create-work' => true,
            ],
            self::ROLE_EDITOR => [
                'view-work' => true,
                'create-work' => true,
                'view-assigned-tasks' => true,
                'edit-own-work' => true,
            ],
            self::ROLE_VIEWER => [
                'view-work' => true,
                'view-own-work' => true,
            ],
            default => [],
        };

        foreach ($rolePermissions as $perm => $value) {
            if ($value === true) {
                $permissions[$perm] = true;
            }
        }
    }

    /**
     * Enforce explicit denial rules and prevent role-overlap ambiguity from granting
     * financial approval or system ownership unintentionally.
     */
    protected function validatePermissionCombination(array $roles, array $permissions): array
    {
        $isSuperAdmin = in_array(self::ROLE_SUPER_ADMIN, $roles, true);
        $hasAdmin = $isSuperAdmin || in_array(self::ROLE_ADMIN, $roles, true);

        // God Settings is exclusively limited to designated active super-admin owners
        if ($isSuperAdmin && $this->isDesignatedOwner()) {
            $permissions['access-god-settings'] = true;
        } else {
            unset($permissions['access-god-settings']);
        }

        // Editors/viewers or mixed external memberships never inherit finance automatically
        if (! $hasAdmin) {
            unset($permissions['access-finance'], $permissions['manage-users'], $permissions['manage-general-settings']);
        }

        return $permissions;
    }

    /**
     * Check if combined roles result in denial of expected access.
     *
     * @param  array<string>  $deniedPermissions  Permissions that remain denied
     */
    public function hasEffectiveDenial(array $deniedPermissions): bool
    {
        $permissions = $this->effectivePermissions();

        foreach ($deniedPermissions as $denied) {
            if (empty($permissions[$denied])) {
                return true;
            }
        }

        return false;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PortalSessionRecord::class);
    }

    public function temporaryAccessGrants(): HasMany
    {
        return $this->hasMany(TemporaryAccessGrant::class);
    }

    public function securityMethods(): HasMany
    {
        return $this->hasMany(SecurityMethod::class);
    }

    public function grantWorkspaceRole(string $role): void
    {
        $this->changeWorkspaceRoles(fn (): bool => $this->addWorkspaceRole($role), pruneDashboard: array_key_exists($role, self::roles()));
    }

    public function replaceStaffRole(string $role): void
    {
        $this->changeWorkspaceRoles(function () use ($role): bool {
            $granted = $this->addWorkspaceRole($role);
            $removed = $this->memberships()->inDefaultWorkspace()
                ->whereIn('role', array_keys(self::roles()))
                ->where('role', '!=', $role)
                ->delete();

            return $granted || $removed > 0;
        }, pruneDashboard: true);
    }

    public function removeStaffRoles(): void
    {
        $this->changeWorkspaceRoles(fn (): bool => $this->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(self::roles()))->delete() > 0, pruneDashboard: true);
    }

    private function addWorkspaceRole(string $role): bool
    {
        return $this->memberships()->firstOrCreate(['workspace_id' => Workspace::defaultId(), 'role' => $role])->wasRecentlyCreated;
    }

    private function changeWorkspaceRoles(Closure $change, bool $pruneDashboard = false): void
    {
        $this->getConnection()->transaction(function () use ($change, $pruneDashboard): void {
            $user = $this->newModelQuery()->lockForUpdate()->findOrFail($this->getKey(), [$this->getKeyName(), 'auth_epoch']);
            if (! $change()) {
                return;
            }

            if ($pruneDashboard) {
                DashboardPreference::pruneFor($user);
            }

            $user->auth_epoch = Str::random(48);
            $user->save();
            $this->auth_epoch = $user->auth_epoch;
            $this->syncOriginalAttribute('auth_epoch');
            $this->unsetRelation('memberships');
        });
    }

    public function scopeStaff(Builder $query): void
    {
        $query->whereHas('memberships', fn (Builder $membership) => $membership->inDefaultWorkspace()->whereIn('role', array_keys(self::roles())));
    }

    /**
     * Apply named scopes based on user role.
     *
     * - Client: default is their own approved business records
     * - Staff: assigned work unless a broader duty has been granted
     * - Private files remain private when their identifier is guessed or copied
     */
    public function scopeNamed(Builder $query): void
    {
        $role = $this->staffRole();

        if (! $role) {
            return;
        }

        $query->when($role === self::ROLE_VIEWER, function ($q) {
            // Viewers can only see their own assigned work
            $q->whereHas('memberships', fn (Builder $membership) =>
                $membership->inDefaultWorkspace()->where('role', self::ROLE_VIEWER)
            );
        });

        $query->when($role === self::ROLE_EDITOR, function ($q) {
            // Editors can see assigned work plus work shared with their team
            $q->where(function ($q) {
                $q->whereHas('memberships', fn (Builder $membership) =>
                    $membership->inDefaultWorkspace()->where('role', self::ROLE_EDITOR)
                )
                    ->orWhereHas('createdTasks', fn (Builder $task) =>
                        $task->sharedWithTeam()
                    );
            });
        });

        $query->when(in_array($role, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true), function ($q) {
            // Admins and super admins have full access unless restricted
            // No additional scope needed - they see everything
        });
    }

    public function scopePrivateFiles(Builder $query): void
    {
        $role = $this->staffRole();

        if (! $role) {
            return;
        }

        // Private files remain private when their identifier is guessed or copied
        $query->when(! in_array($role, [self::ROLE_SUPER_ADMIN], true), function ($q) {
            $q->where('owner_user_id', $this->getKey());
        });
    }

    public function staffRole(): ?string
    {
        $validRoles = array_keys(self::roles());

        if ($this->relationLoaded('memberships')) {
            $workspaceId = Workspace::defaultId();
            $roles = $this->getRelation('memberships')
                ->where('workspace_id', $workspaceId)
                ->whereIn('role', $validRoles)
                ->pluck('role')
                ->all();
        } else {
            $roles = $this->memberships()->inDefaultWorkspace()->whereIn('role', $validRoles)->pluck('role')->all();
        }

        return array_values(array_intersect($validRoles, $roles))[0] ?? null;
    }

    public function accountStatus(): ?AccountStatus
    {
        return AccountStatus::tryFrom((string) $this->status);
    }

    public function isActive(): bool
    {
        return $this->accountStatus() === AccountStatus::Active;
    }

    /**
     * Check whether this user holds any unrevoked temporary grant past its expiry.
     */
    public function hasExpiredTemporaryAccess(): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('temporary_access_grants')) {
            return false;
        }

        return $this->temporaryAccessGrants()
            ->where('workspace_id', Workspace::defaultId())
            ->whereNull('revoked_at')
            ->where('expires_at', '<=', now())
            ->exists();
    }

    public function isSuspended(): bool
    {
        return $this->accountStatus() === AccountStatus::Suspended;
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
        }

        return mb_strtoupper(mb_substr((string) $this->name, 0, 2));
    }

    public function avatarUrl(): ?string
    {
        if (! is_string($this->avatar_path) || $this->avatar_path === '') {
            return null;
        }

        return route('admin.profile.avatar.show', [
            'user' => $this->getKey(),
            'v' => substr(md5($this->avatar_path), 0, 8),
        ]);
    }
}
