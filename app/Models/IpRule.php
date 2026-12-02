<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpRule extends Model
{
    public $timestamps = false;

    public const TYPE_BLOCK = 'block';

    public const TYPE_ALLOW = 'allow';

    public const SCOPE_ALL = 'all';

    public const SCOPE_ADMIN = 'admin';

    protected $fillable = [
        'ip_address',
        'rule_type',
        'scope',
        'reason',
        'expires_at',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(static function (Builder $nested): void {
            $nested->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }
}
