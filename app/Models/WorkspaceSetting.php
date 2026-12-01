<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceSetting extends Model
{
    protected $fillable = [
        'workspace_id',
        'setting_key',
        'value',
        'version',
        'updated_by',
    ];

    protected $casts = [
        'version' => 'integer',
    ];
}
