<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsConsentRecord extends Model
{
    protected $fillable = [
        'record_id',
        'purpose',
        'decision',
        'policy_version',
        'signal_state',
        'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
    ];
}
