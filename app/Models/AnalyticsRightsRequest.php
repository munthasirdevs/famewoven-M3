<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsRightsRequest extends Model
{
    protected $fillable = [
        'request_id',
        'request_type',
        'identifier_hash',
        'status',
        'records_affected',
        'requested_by_user_id',
        'requested_at',
        'fulfilled_at',
    ];

    protected $casts = [
        'records_affected' => 'integer',
        'requested_at' => 'datetime',
        'fulfilled_at' => 'datetime',
    ];
}
