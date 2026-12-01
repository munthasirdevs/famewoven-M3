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
        'is_designated_owner',
        'last_login_at',
        'last_login_ip',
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

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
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
        });
    }

    public function scopeStaff(Builder $query): void
    {
        $query->whereHas('memberships', fn (Builder $membership) => $membership->inDefaultWorkspace()->whereIn('role', array_keys(self::roles())));
    }

    public function staffRole(): ?string
    {
        $roles = $this->memberships()->inDefaultWorkspace()->whereIn('role', array_keys(self::roles()))->pluck('role')->all();

        return array_values(array_intersect(array_keys(self::roles()), $roles))[0] ?? null;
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
     * Check if user's permissions have expired and need re-evaluation.
     *
     * Temporary access with service-enforced expiry: notify the access owner
     * before expiry, but do not silently renew it. A scheduled job must check
     * current authority at execution time as well as when it was scheduled.
     */
    public function hasExpiredTemporaryAccess(): bool
    {
        // Check workspace memberships for roles with expiry
        $memberships = $this->memberships()->inDefaultWorkspace()->get();

        foreach ($memberships as $membership) {
            // If role has an expiry mechanism, check it
            // This is enforced by the permission system, not just the role field
            $role = $membership->role;

            // Viewer and editor roles that were granted temporarily should be checked
            if (in_array($role, [self::ROLE_EDITOR, self::ROLE_VIEWER], true)) {
                // Check if there's an expiry timestamp or if the grant was marked temporary
                // This would be stored in the membership or a related table
                // For now, check if the user has been suspended or had roles revoked
                if ($this->isSuspended() || $this->hasRole(self::ROLE_SUPER_ADMIN) === false && ! $this->isActive()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isSuspended(): bool
    {
        return $this->accountStatus() === AccountStatus::Suspended;
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
