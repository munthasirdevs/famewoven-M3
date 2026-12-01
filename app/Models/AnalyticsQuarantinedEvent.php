<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsQuarantinedEvent extends Model
{
    protected $fillable = [
        'event_id',
        'site_id',
        'event_type',
        'path',
        'quarantine_reason',
        'payload_digest',
        'quarantined_at',
    ];

    protected $casts = [
        'quarantined_at' => 'datetime',
    ];
}
