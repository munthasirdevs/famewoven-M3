<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrafficDailyAggregate extends Model
{
    protected $fillable = [
        'aggregate_date',
        'site_id',
        'path',
        'source_category',
        'device_type',
        'traffic_classification',
        'page_views',
        'conversions',
        'event_count',
    ];

    protected $casts = [
        'page_views' => 'integer',
        'conversions' => 'integer',
        'event_count' => 'integer',
    ];
}
