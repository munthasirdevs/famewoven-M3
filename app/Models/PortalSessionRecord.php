<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalSessionRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'auth_epoch',
        'portal',
        'device_description',
        'ip_address',
        'device_name',
        'browser',
        'os',
        'country',
        'created_at',
        'last_activity_at',
        'expires_at',
        'remember_token_hash',
        'mfa_verified',
    ];

    protected $hidden = ['user_id', 'auth_epoch', 'remember_token_hash'];

    protected function casts(): array
    {
        return [
            'created_at' => 'integer',
            'last_activity_at' => 'integer',
            'expires_at' => 'integer',
            'mfa_verified' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
