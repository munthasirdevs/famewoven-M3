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
    ];

    protected $hidden = ['user_id', 'auth_epoch'];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'integer',
            'expires_at' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
