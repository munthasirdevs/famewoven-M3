<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceConnection extends Model
{
    protected $fillable = [
        'workspace_id',
        'service_key',
        'name',
        'purpose',
        'account_identity',
        'permission_scope',
        'status',
        'masked_secret',
        'secret_encrypted',
        'pending_sync_count',
        'last_synced_at',
        'disconnected_at',
    ];

    protected $hidden = ['secret_encrypted'];

    protected $casts = [
        'pending_sync_count' => 'integer',
        'last_synced_at' => 'datetime',
        'disconnected_at' => 'datetime',
    ];
}
