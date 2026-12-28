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
            'staff_pages' => 'array',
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
    public const ROLE_ADMIN = 'admin';
    public const ROLE_STAFF = 'staff';

    public static function roles(): array
    {
        return [self::ROLE_STAFF => 'Staff', self::ROLE_ADMIN => 'Admin'];
    }

    /**
     * Check if user has specific role or one of given roles.
     */
    public function hasRole(string|array $roles): bool
    {
        return $this->memberships()->inDefaultWorkspace()->whereIn('role', (array) $roles)->exists();
    }

    public static function activeAdministrators(): Builder
    {
        return static::query()->where('status', AccountStatus::Active->value)
            ->whereHas('memberships', fn (Builder $query) => $query->inDefaultWorkspace()->where('role', self::ROLE_ADMIN));
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function hasPage(string $key): bool
    {
        return in_array($key, $this->staff_pages ?? [], true);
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
        return $this->isAdmin() || ($this->hasRole(self::ROLE_STAFF) && $this->hasPage('edit-intake'));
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
        if (in_array(self::ROLE_ADMIN, $roles, true)) {
            return array_fill_keys(['view-all-records', 'manage-users', 'manage-general-settings', 'view-work',
                'create-work', 'access-finance', 'manage-integrations', 'access-god-settings'], true);
        }
        if (! in_array(self::ROLE_STAFF, $roles, true)) {
            return [];
        }

        return array_filter([
            'view-work' => $this->hasPage('projects'),
            'create-work' => $this->hasPage('projects') && $this->hasPage('create-work'),
            'view-assigned-tasks' => $this->hasPage('projects'),
            'access-finance' => $this->hasPage('finance'),
        ]);
    }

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
        if (array_key_exists($role, self::roles())) {
            $this->replaceStaffRole($role);

            return;
        }
        $this->changeWorkspaceRoles(fn (): bool => $this->addWorkspaceRole($role));
    }

    public function replaceStaffRole(string $role): void
    {
        $this->changeWorkspaceRoles(function () use ($role): bool {
            $granted = $this->addWorkspaceRole($role);
            $removed = $this->memberships()->inDefaultWorkspace()
                ->whereIn('role', array_keys(self::roles()))
                ->where('role', '!=', $role)
                ->delete();

            if ($removed > 0) {
                $this->forceFill(['staff_title' => null, 'staff_pages' => null])->save();
            }

            return $granted || $removed > 0;
        }, pruneDashboard: true);
    }

    public function removeStaffRoles(): void
    {
        $this->forceFill(['staff_pages' => null, 'staff_title' => null])->save();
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
            $user = $this->newModelQuery()->lockForUpdate()->findOrFail($this->getKey(), [$this->getKeyName(), 'auth_epoch', 'staff_pages']);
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

        $query->when($role === self::ROLE_STAFF, fn ($q) => $q->whereKey($this->getKey()));
    }

    public function scopePrivateFiles(Builder $query): void
    {
        $role = $this->staffRole();

        if (! $role) {
            return;
        }

        // Private files remain private when their identifier is guessed or copied
        $query->when($role !== self::ROLE_ADMIN, function ($q) {
            $q->where('owner_user_id', $this->getKey());
        });
    }

    public function staffRole(): ?string
    {
        $validRoles = [self::ROLE_ADMIN, self::ROLE_STAFF];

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
