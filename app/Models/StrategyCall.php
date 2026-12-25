<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StrategyCall extends Model
{
    use HasFactory;

    protected $fillable = [
        'submission_id',
        'service',
        'name',
        'company_name',
        'email',
        'phone',
        'goal',
        'budget',
        'details',
        'status',
        'notes',
    ];
}
