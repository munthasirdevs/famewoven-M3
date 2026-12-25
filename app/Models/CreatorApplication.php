<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreatorApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'submission_id',
        'name',
        'platform',
        'handle',
        'profile_link',
        'niche',
        'topics',
        'audience_size',
        'follower_count',
        'email',
        'preferred_contact',
        'alternate_contact',
        'availability',
        'rate_currency',
        'rate_dedicated_post',
        'rate_thread',
        'rate_quote_post',
        'rate_repost',
        'rate_notes',
        'status',
        'notes',
    ];

    protected $casts = [
        'topics' => 'array',
        'follower_count' => 'integer',
        'rate_dedicated_post' => 'decimal:2',
        'rate_thread' => 'decimal:2',
        'rate_quote_post' => 'decimal:2',
        'rate_repost' => 'decimal:2',
    ];
}
