<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GodIntegrationSecret extends Model
{
    protected $fillable = [
        'secret_key',
        'label',
        'masked_value',
        'secret_encrypted',
        'rotation_version',
        'rotated_by',
        'last_rotated_at',
    ];

    protected $hidden = [
        'secret_encrypted',
    ];

    protected $casts = [
        'rotation_version' => 'integer',
        'last_rotated_at' => 'datetime',
    ];
}
