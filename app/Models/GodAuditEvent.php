<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GodAuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'sequence_no',
        'event_uuid',
        'event_type',
        'category',
        'actor_user_id',
        'approver_user_id',
        'proposal_id',
        'summary',
        'metadata_json',
        'prev_hash',
        'entry_hash',
        'created_at',
    ];

    protected $casts = [
        'sequence_no' => 'integer',
        'created_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
