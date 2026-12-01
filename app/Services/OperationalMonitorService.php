<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class OperationalMonitorService
{
    public function recordAlert(string $category, string $severity, string $title, string $details, ?User $owner = null): stdClass
    {
        $wsId = Workspace::defaultId();
        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();

        // Automatically redact secret-like tokens/passwords before persisting logs or alerts (SEC7)
        $safeDetails = $this->redactSecrets($details);

        DB::table('operational_alerts')->insert([
            'id' => $id,
            'workspace_id' => $wsId,
            'category' => Str::limit($category, 40, ''),
            'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'warning',
            'title' => Str::limit($title, 180, ''),
            'details' => Str::limit($safeDetails, 2000, ''),
            'owner_user_id' => $owner?->getKey(),
            'status' => 'open',
            'retry_count' => 0,
            'max_retries' => 3,
            'next_retry_at' => now()->addSeconds(60)->toDateTimeString(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('operational_alerts')->where('id', $id)->first();
    }

    public function advanceRetryWithBackoff(string $alertId): stdClass
    {
        $alert = DB::table('operational_alerts')->where('id', $alertId)->firstOrFail();
        $nextCount = (int) $alert->retry_count + 1;
        $exhausted = $nextCount >= (int) $alert->max_retries;

        // Progressive backoff: 60s -> 300s -> 900s
        $backoffSeconds = match ($nextCount) {
            1 => 60,
            2 => 300,
            default => 900,
        };

        DB::table('operational_alerts')->where('id', $alertId)->update([
            'retry_count' => $nextCount,
            'category' => $exhausted ? 'retry_exhausted' : $alert->category,
            'severity' => $exhausted ? 'critical' : $alert->severity,
            'next_retry_at' => $exhausted ? null : now()->addSeconds($backoffSeconds)->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        return DB::table('operational_alerts')->where('id', $alertId)->first();
    }

    public function recordBackupVerification(
        User $actor,
        string $label,
        string $scopeSummary,
        string $storageLocation,
        bool $restoreTested = false,
        ?int $rtoSeconds = null,
        ?string $notes = null
    ): stdClass {
        $wsId = Workspace::defaultId();
        $counts = [
            'users' => DB::table('users')->count(),
            'work_projects' => DB::table('work_projects')->count(),
            'invoices' => DB::table('invoices')->count(),
            'forms' => DB::table('forms')->count(),
            'sheet_workbooks' => DB::table('sheet_workbooks')->count(),
            'documents' => DB::table('documents')->count(),
            'finance_journals' => DB::table('finance_journals')->count(),
        ];

        $payload = json_encode($counts, JSON_THROW_ON_ERROR);
        $checksum = hash('sha256', "{$label}|{$scopeSummary}|{$payload}");
        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();

        DB::table('backup_verification_logs')->insert([
            'id' => $id,
            'workspace_id' => $wsId,
            'backup_label' => Str::limit($label, 120, ''),
            'scope_summary' => Str::limit($scopeSummary, 255, ''),
            'storage_location' => Str::limit($storageLocation, 255, ''),
            'encrypted' => true,
            'record_counts_json' => $payload,
            'checksum_sha256' => $checksum,
            'status' => 'verified',
            'verified_by_user_id' => $actor->getKey(),
            'verified_at' => $now,
            'restore_tested_at' => $restoreTested ? $now : null,
            'rto_seconds' => $rtoSeconds,
            'notes' => $notes,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('backup_verification_logs')->where('id', $id)->first();
    }

    public function redactSecrets(string $text): string
    {
        $clean = preg_replace('/(Bearer\s+)[A-Za-z0-9\.\-_]+/i', '$1[REDACTED]', $text) ?? $text;
        $clean = preg_replace('/(api[_-]?key|secret|password|token)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', $clean) ?? $clean;

        return $clean;
    }
}
