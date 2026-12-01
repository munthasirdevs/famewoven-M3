<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsIngestionFailure extends Model
{
    protected $fillable = [
        'stage',
        'error_code',
        'reason',
        'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];
}
