<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GodRestoreDryRun extends Model
{
    protected $fillable = [
        'run_id',
        'snapshot_db_id',
        'isolated_sandbox',
        'checksum_valid',
        'duplicates_detected',
        'passed',
        'report_summary',
        'executed_by',
        'executed_at',
    ];

    protected $casts = [
        'isolated_sandbox' => 'boolean',
        'checksum_valid' => 'boolean',
        'duplicates_detected' => 'boolean',
        'passed' => 'boolean',
        'executed_at' => 'datetime',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(GodBackupSnapshot::class, 'snapshot_db_id');
    }
}
