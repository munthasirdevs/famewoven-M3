<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GodSettingPolicy extends Model
{
    protected $fillable = [
        'category',
        'policy_key',
        'value',
        'version',
        'updated_by',
    ];

    protected $casts = [
        'version' => 'integer',
    ];
}
