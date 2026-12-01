<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspacePrivacyProposal extends Model
{
    protected $fillable = [
        'workspace_id',
        'proposal_id',
        'data_category',
        'current_days',
        'proposed_days',
        'affected_records_preview',
        'holds_preserved',
        'status',
        'proposed_by',
        'approved_by',
        'reason',
        'applied_at',
    ];

    protected $casts = [
        'current_days' => 'integer',
        'proposed_days' => 'integer',
        'affected_records_preview' => 'integer',
        'holds_preserved' => 'integer',
        'applied_at' => 'datetime',
    ];
}
