<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GodChangeRequest extends Model
{
    protected $fillable = [
        'proposal_id',
        'category',
        'change_type',
        'summary',
        'payload_json',
        'secret_payload_encrypted',
        'proposal_hash',
        'approved_hash',
        'approval_mode',
        'status',
        'proposed_by',
        'approved_by',
        'reason',
        'failure_reason',
        'approved_at',
        'applied_at',
    ];

    protected $hidden = [
        'secret_payload_encrypted',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
