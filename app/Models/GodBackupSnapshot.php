<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GodBackupSnapshot extends Model
{
    protected $fillable = [
        'snapshot_id',
        'label',
        'checksum_sha256',
        'invoice_count',
        'payment_count',
        'user_count',
        'encrypted',
        'status',
        'created_by',
        'captured_at',
    ];

    protected $casts = [
        'invoice_count' => 'integer',
        'payment_count' => 'integer',
        'user_count' => 'integer',
        'encrypted' => 'boolean',
        'captured_at' => 'datetime',
    ];
}
