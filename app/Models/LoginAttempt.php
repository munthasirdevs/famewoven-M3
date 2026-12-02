<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginAttempt extends Model
{
    public $timestamps = false;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILURE = 'failure';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_MFA_PENDING = 'mfa_pending';

    protected $fillable = [
        'user_id',
        'portal',
        'email',
        'ip_address',
        'device_name',
        'browser',
        'os',
        'country',
        'status',
        'failure_reason',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
