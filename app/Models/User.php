<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Gate;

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
        ];
    }

    protected static function booted(): void
    {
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
        $this->memberships()->firstOrCreate(['workspace_id' => Workspace::defaultId(), 'role' => $role]);
    }

    public function replaceStaffRole(string $role): void
    {
        $this->grantWorkspaceRole($role);
        $this->memberships()->inDefaultWorkspace()
            ->whereIn('role', array_keys(self::roles()))
            ->where('role', '!=', $role)
            ->delete();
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

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
