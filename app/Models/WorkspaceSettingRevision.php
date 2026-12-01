<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceSettingRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'workspace_id',
        'revision_id',
        'setting_key',
        'version',
        'old_value',
        'new_value',
        'reason',
        'actor_user_id',
        'is_rollback',
        'rolled_back_from_version',
        'effective_at',
        'created_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'is_rollback' => 'boolean',
        'rolled_back_from_version' => 'integer',
        'effective_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
