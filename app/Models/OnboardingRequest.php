<?php

namespace App\Models;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingRequest extends Model
{
    protected $fillable = [
        'workspace_id',
        'email',
        'name',
        'purpose',
        'role',
        'status',
        'user_id',
        'issued_by_user_id',
        'reviewed_by_user_id',
        'expires_at',
        'verified_at',
        'reviewed_at',
    ];

    protected $hidden = ['token_digest'];

    protected function casts(): array
    {
        return [
            'status' => OnboardingStatus::class,
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scopeAwaitingReview(Builder $query, int $workspaceId): void
    {
        // Keep the queue aligned with the exact strings the review action accepts.
        $pair = $this->purposeRoleMatch();

        $query->where('workspace_id', $workspaceId)
            ->where('status', OnboardingStatus::PendingApproval->value)
            ->whereNotNull('verified_at')
            ->where(function (Builder $external) use ($pair): void {
                foreach ([Portal::Influencer, Portal::Partner, Portal::Client] as $portal) {
                    $external->orWhereRaw("($pair)", [$portal->value, $portal->roles()[0]]);
                }
            });
    }

    public function scopeForExternalPortal(Builder $query, Portal $portal): void
    {
        $query->whereRaw($this->purposeRoleMatch(), [$portal->value, $portal->roles()[0]]);
    }

    private function purposeRoleMatch(): string
    {
        return in_array($this->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? 'CAST(purpose AS BINARY) = ? AND CAST(role AS BINARY) = ?'
            : 'purpose = ? AND role = ?';
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
