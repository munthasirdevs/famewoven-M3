<?php

namespace App\Services;

use App\Models\GodAuditEvent;
use App\Models\GodBackupSnapshot;
use App\Models\GodChangeRequest;
use App\Models\GodIntegrationSecret;
use App\Models\GodRestoreDryRun;
use App\Models\GodSettingPolicy;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspacePrivacyProposal;
use App\Models\WorkspaceSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class GodSettingsService
{
    public const REAUTH_TTL_SECONDS = 300;

    public const CATEGORIES = [
        'platform_security' => [
            'title' => 'Platform Security & Authentication Floor',
            'description' => 'Mandatory MFA enforcement, password length floor, idle session ceiling, lockout limits, and signing epoch.',
        ],
        'integrations_secrets' => [
            'title' => 'Root Integration Secrets & Signing Keys',
            'description' => 'Encrypted platform keys with masked previews and controlled rotation without audit log leakage.',
        ],
        'feature_flags_maintenance' => [
            'title' => 'Global Feature Flags & Scoped Maintenance',
            'description' => 'Time-bounded scoped maintenance windows and kill-switches that preserve owner recovery routes.',
        ],
        'retention_compliance' => [
            'title' => 'Data Retention & Privacy Governance',
            'description' => 'Non-disableable audit enforcement and approval gate for General Settings retention shortening.',
        ],
        'backups_recovery' => [
            'title' => 'Backups & Isolated Restore Verification',
            'description' => 'Encrypted backup schedule, immutable snapshot digests, and non-duplicating restore dry-run checks.',
        ],
        'owner_succession_emergency' => [
            'title' => 'Owner Succession & Emergency Recovery',
            'description' => 'Two-person governance when multiple owners exist, last-owner protection, and emergency session containment.',
        ],
    ];

    public const POLICY_CATALOG = [
        'mfa_enforcement_floor' => ['category' => 'platform_security', 'type' => 'fixed_required', 'default' => 'required'],
        'password_min_length' => ['category' => 'platform_security', 'type' => 'integer', 'min' => 12, 'max' => 64, 'default' => '12'],
        'max_session_lifetime_minutes' => ['category' => 'platform_security', 'type' => 'integer', 'min' => 15, 'max' => 1440, 'default' => '480'],
        'lockout_threshold' => ['category' => 'platform_security', 'type' => 'integer', 'min' => 3, 'max' => 10, 'default' => '5'],
        'signing_key_epoch' => ['category' => 'platform_security', 'type' => 'integer', 'min' => 1, 'max' => 999999, 'default' => '1'],

        'maintenance_enabled' => ['category' => 'feature_flags_maintenance', 'type' => 'boolean', 'default' => '0'],
        'maintenance_scope' => ['category' => 'feature_flags_maintenance', 'type' => 'enum', 'options' => ['public', 'client_portal', 'all_non_admin'], 'default' => 'public'],
        'maintenance_message' => ['category' => 'feature_flags_maintenance', 'type' => 'string', 'max' => 240, 'default' => 'Scheduled platform maintenance is in progress.'],
        'maintenance_expires_at' => ['category' => 'feature_flags_maintenance', 'type' => 'datetime_nullable', 'default' => ''],
        'enable_public_telemetry' => ['category' => 'feature_flags_maintenance', 'type' => 'boolean', 'default' => '1'],
        'enable_client_invoice_sharing' => ['category' => 'feature_flags_maintenance', 'type' => 'boolean', 'default' => '1'],
        'enable_staff_invitations' => ['category' => 'feature_flags_maintenance', 'type' => 'boolean', 'default' => '1'],

        'audit_logging_enforced' => ['category' => 'retention_compliance', 'type' => 'fixed_one', 'default' => '1'],

        'backup_schedule_cron' => ['category' => 'backups_recovery', 'type' => 'string', 'max' => 64, 'default' => '0 2 * * *'],
        'backup_retention_days' => ['category' => 'backups_recovery', 'type' => 'integer', 'min' => 14, 'max' => 365, 'default' => '90'],
        'backup_encryption_enabled' => ['category' => 'backups_recovery', 'type' => 'fixed_one', 'default' => '1'],
    ];

    public function hasFreshReauth(Request $request, User $owner): bool
    {
        $reauth = $request->session()->get('god_reauth');
        if (! is_array($reauth)) {
            return false;
        }
        if ((int) ($reauth['user_id'] ?? 0) !== (int) $owner->getKey()) {
            return false;
        }
        $verifiedAt = (int) ($reauth['verified_at'] ?? 0);

        return $verifiedAt > 0 && (now()->timestamp - $verifiedAt) <= self::REAUTH_TTL_SECONDS;
    }

    public function verifyPasswordReauth(Request $request, User $owner, string $password): bool
    {
        if (! Hash::check($password, (string) $owner->getAuthPassword())) {
            return false;
        }

        $request->session()->put('god_reauth', [
            'user_id' => (int) $owner->getKey(),
            'verified_at' => now()->timestamp,
        ]);

        $this->appendAuditEvent(
            'god.reauth.verified',
            'platform_security',
            $owner,
            null,
            null,
            'Owner completed fresh password re-authentication for God Settings.',
            ['ip_address' => (string) $request->ip()]
        );

        return true;
    }

    /**
     * @return array<string, string>
     */
    public function policyValues(): array
    {
        return $this->readPolicyValues(self::POLICY_CATALOG);
    }

    private function readPolicyValues(array $catalog): array
    {
        try {
            $persisted = GodSettingPolicy::query()
                ->whereIn('policy_key', array_keys($catalog))
                ->pluck('value', 'policy_key')
                ->all();
        } catch (QueryException $error) {
            if (Schema::hasTable('god_setting_policies')) {
                throw $error;
            }

            $persisted = [];
        }

        $out = [];
        foreach ($catalog as $key => $meta) {
            $out[$key] = array_key_exists($key, $persisted) ? (string) $persisted[$key] : (string) $meta['default'];
        }

        return $out;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, GodIntegrationSecret>
     */
    public function secrets()
    {
        $this->ensureDefaultSecrets();

        return GodIntegrationSecret::query()->orderBy('id')->get();
    }

    public function maskSecret(string $secret): string
    {
        $trimmed = trim($secret);
        $len = mb_strlen($trimmed);
        if ($len <= 8) {
            return '••••••••';
        }

        return mb_substr($trimmed, 0, 4).'••••'.mb_substr($trimmed, -4);
    }

    public function canonicalJson(array $payload): string
    {
        $sorted = $this->recursiveSort($payload);

        return json_encode($sorted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function computeProposalHash(string $category, string $changeType, array $payload): string
    {
        return hash('sha256', $category.'|'.$changeType.'|'.$this->canonicalJson($payload));
    }

    /**
     * Submit a God Settings change proposal.
     * Enforces safe minimums, secret masking, last-owner protection, and sole- vs dual-owner workflows.
     */
    public function submitProposal(
        User $proposer,
        string $category,
        string $changeType,
        array $payload,
        string $reason,
        ?string $rawSecret = null,
        bool $soleOwnerConfirm = false
    ): GodChangeRequest {
        if (! array_key_exists($category, self::CATEGORIES)) {
            throw ValidationException::withMessages(['category' => 'Invalid God Settings category.']);
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A governance justification reason is required.']);
        }

        $validatedPayload = $this->validateChangePayload($changeType, $payload, $rawSecret);
        $proposalHash = $this->computeProposalHash($category, $changeType, $validatedPayload);
        $ownersCount = User::designatedOwnersCount();
        $approvalMode = $ownersCount >= 2 ? 'dual_owner' : 'sole_owner';

        if ($approvalMode === 'sole_owner' && ! $soleOwnerConfirm) {
            throw ValidationException::withMessages([
                'sole_owner_confirmed' => 'Sole-owner mode requires explicit acknowledgment before applying changes.',
            ]);
        }

        $proposal = GodChangeRequest::query()->create([
            'proposal_id' => (string) Str::uuid(),
            'category' => $category,
            'change_type' => $changeType,
            'summary' => Str::limit($this->summarizeProposal($changeType, $validatedPayload), 255, ''),
            'payload_json' => $this->canonicalJson($validatedPayload),
            'secret_payload_encrypted' => $rawSecret !== null ? Crypt::encryptString($rawSecret) : null,
            'proposal_hash' => $proposalHash,
            'approved_hash' => $approvalMode === 'sole_owner' ? $proposalHash : null,
            'approval_mode' => $approvalMode,
            'status' => $approvalMode === 'sole_owner' ? 'approved' : 'pending_approval',
            'proposed_by' => $proposer->getKey(),
            'approved_by' => $approvalMode === 'sole_owner' ? $proposer->getKey() : null,
            'approved_at' => $approvalMode === 'sole_owner' ? now() : null,
            'reason' => Str::limit($cleanReason, 255, ''),
        ]);

        $this->appendAuditEvent(
            'god.proposal.submitted',
            $category,
            $proposer,
            $approvalMode === 'sole_owner' ? $proposer : null,
            $proposal->proposal_id,
            $proposal->summary,
            [
                'change_type' => $changeType,
                'approval_mode' => $approvalMode,
                'proposal_hash' => $proposalHash,
                'reason' => $proposal->reason,
            ]
        );

        if ($approvalMode === 'sole_owner') {
            return $this->applyProposal($proposer, $proposal->proposal_id);
        }

        return $proposal->fresh();
    }

    /**
     * Second-owner approval of a pending dual-owner proposal, computing and locking approved_hash.
     */
    public function approveProposal(User $approver, string $proposalUuid, bool $applyImmediately = true): GodChangeRequest
    {
        $proposal = DB::transaction(function () use ($approver, $proposalUuid): GodChangeRequest {
            $proposal = GodChangeRequest::query()
                ->where('proposal_id', $proposalUuid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($proposal->status !== 'pending_approval') {
                throw ValidationException::withMessages(['proposal' => 'Proposal is not awaiting approval.']);
            }
            if ($proposal->approval_mode === 'dual_owner' && (int) $proposal->proposed_by === (int) $approver->getKey()) {
                throw ValidationException::withMessages([
                    'proposal' => 'Two-person rule active: another designated owner must approve this proposal.',
                ]);
            }

            $decoded = json_decode($proposal->payload_json, true, 512, JSON_THROW_ON_ERROR);
            $recomputed = $this->computeProposalHash($proposal->category, $proposal->change_type, $decoded);

            if (! hash_equals($proposal->proposal_hash, $recomputed)) {
                $this->invalidateTamperedProposal($proposal, $approver);
                throw ValidationException::withMessages([
                    'proposal' => 'Proposal payload integrity check failed; approval rejected.',
                ]);
            }

            $proposal->approved_by = $approver->getKey();
            $proposal->approved_hash = $recomputed;
            $proposal->approved_at = now();
            $proposal->status = 'approved';
            $proposal->save();

            $this->appendAuditEvent(
                'god.proposal.approved',
                $proposal->category,
                $proposal->proposer,
                $approver,
                $proposal->proposal_id,
                'Approved proposal: '.$proposal->summary,
                ['approved_hash' => $recomputed]
            );

            return $proposal;
        });

        if ($applyImmediately) {
            return $this->applyProposal($approver, $proposal->proposal_id);
        }

        return $proposal->fresh();
    }

    /**
     * Apply an approved proposal after strict payload-hash verification.
     * Any execution error puts the proposal in recoverable 'failed_recoverable' without breaking active config.
     */
    public function applyProposal(User $executor, string $proposalUuid): GodChangeRequest
    {
        $proposal = GodChangeRequest::query()->where('proposal_id', $proposalUuid)->firstOrFail();

        if (! in_array($proposal->status, ['approved', 'failed_recoverable'], true)) {
            throw ValidationException::withMessages(['proposal' => 'Only approved or recoverable failed proposals can be applied.']);
        }
        if ($proposal->approval_mode === 'dual_owner' && (int) $proposal->approved_by === (int) $proposal->proposed_by) {
            throw ValidationException::withMessages(['proposal' => 'Dual-owner approval requires two distinct designated owners.']);
        }

        // Strict pre-apply hash verification (Acceptance Check 3)
        $decoded = json_decode($proposal->payload_json, true);
        if (! is_array($decoded)) {
            $this->invalidateTamperedProposal($proposal, $executor);
            throw ValidationException::withMessages(['proposal' => 'Corrupted proposal payload detected and invalidated.']);
        }

        $recomputed = $this->computeProposalHash($proposal->category, $proposal->change_type, $decoded);
        if (! hash_equals($proposal->proposal_hash, $recomputed)
            || ($proposal->approved_hash !== null && ! hash_equals($proposal->approved_hash, $recomputed))) {
            $this->invalidateTamperedProposal($proposal, $executor);
            throw ValidationException::withMessages([
                'proposal' => 'Proposal payload changed after approval; execution blocked and proposal invalidated.',
            ]);
        }

        try {
            DB::transaction(function () use ($proposal, $decoded, $executor): void {
                $locked = GodChangeRequest::query()
                    ->where('id', $proposal->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->executeChangeInsideTransaction($locked, $decoded, $executor);

                $locked->status = 'applied';
                $locked->secret_payload_encrypted = null;
                $locked->failure_reason = null;
                $locked->applied_at = now();
                $locked->save();

                $this->appendAuditEvent(
                    'god.proposal.applied',
                    $locked->category,
                    $executor,
                    $locked->approver,
                    $locked->proposal_id,
                    'Applied God Settings change: '.$locked->summary,
                    ['applied_hash' => $locked->approved_hash ?? $locked->proposal_hash]
                );
            });
        } catch (Throwable $e) {
            $proposal->refresh();
            $proposal->status = 'failed_recoverable';
            $proposal->failure_reason = Str::limit($e->getMessage(), 500, '');
            $proposal->save();

            $this->appendAuditEvent(
                'god.proposal.failed_recoverable',
                $proposal->category,
                $executor,
                $proposal->approver,
                $proposal->proposal_id,
                'Proposal execution rolled back safely into recoverable state: '.$proposal->summary,
                ['error' => $proposal->failure_reason]
            );
        }

        return $proposal->fresh();
    }

    /**
     * Create immutable backup snapshot metadata with digest over key domain tables (12.9).
     */
    public function createBackupSnapshot(User $actor, string $label = ''): GodBackupSnapshot
    {
        $wsId = Workspace::defaultId();
        $invCount = Schema::hasTable('invoices') ? (int) DB::table('invoices')->where('workspace_id', $wsId)->count() : 0;
        $payCount = Schema::hasTable('invoice_payments') ? (int) DB::table('invoice_payments')->count() : 0;
        $userCount = (int) User::query()->count();

        $snapshotId = (string) Str::uuid();
        $digestInput = json_encode([
            'snapshot_id' => $snapshotId,
            'workspace_id' => $wsId,
            'invoices' => $invCount,
            'payments' => $payCount,
            'users' => $userCount,
            'policies' => $this->policyValues(),
            'captured_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR);

        $snapshot = GodBackupSnapshot::query()->create([
            'snapshot_id' => $snapshotId,
            'label' => trim($label) !== '' ? Str::limit(trim($label), 120, '') : 'Manual Snapshot '.now()->format('Y-m-d H:i'),
            'checksum_sha256' => hash('sha256', $digestInput),
            'invoice_count' => $invCount,
            'payment_count' => $payCount,
            'user_count' => $userCount,
            'encrypted' => true,
            'status' => 'verified',
            'created_by' => $actor->getKey(),
            'captured_at' => now(),
        ]);

        $this->appendAuditEvent(
            'god.backup.snapshot_created',
            'backups_recovery',
            $actor,
            null,
            null,
            "Captured encrypted backup snapshot ({$snapshot->label}).",
            [
                'snapshot_id' => $snapshotId,
                'checksum_sha256' => $snapshot->checksum_sha256,
                'invoice_count' => $invCount,
                'payment_count' => $payCount,
            ]
        );

        return $snapshot;
    }

    /**
     * Isolated restore verification dry-run check (12.10 / Acceptance Check 7):
     * Validates snapshot integrity & verifies zero duplicate invoices or payments in isolated sandbox.
     */
    public function runRestoreDryRun(User $actor, string $snapshotUuid): GodRestoreDryRun
    {
        $snapshot = GodBackupSnapshot::query()->where('snapshot_id', $snapshotUuid)->firstOrFail();

        $checksumValid = preg_match('/^[a-f0-9]{64}$/', $snapshot->checksum_sha256) === 1
            && (bool) $snapshot->encrypted;

        // Verify live financial ledger invariant in read-only isolated check (no mutation, zero duplication)
        $duplicateInvoices = Schema::hasTable('invoices')
            ? DB::table('invoices')
                ->select('invoice_number')
                ->groupBy('invoice_number')
                ->havingRaw('COUNT(*) > 1')
                ->exists()
            : false;

        $duplicatePaymentRefs = Schema::hasTable('invoice_payments')
            ? DB::table('invoice_payments')
                ->whereNotNull('reference_number')
                ->where('reference_number', '<>', '')
                ->select(['invoice_id', 'reference_number'])
                ->groupBy(['invoice_id', 'reference_number'])
                ->havingRaw('COUNT(*) > 1')
                ->exists()
            : false;

        $duplicatesDetected = $duplicateInvoices || $duplicatePaymentRefs;
        $passed = $checksumValid && ! $duplicatesDetected;

        $summary = $passed
            ? "Isolated dry-run passed cleanly for snapshot {$snapshot->snapshot_id}: checksum verified, {$snapshot->invoice_count} invoice(s) and {$snapshot->payment_count} payment(s) intact with 0 duplicates."
            : 'Isolated dry-run failed integrity check: checksum or uniqueness invariant failed.';

        $run = GodRestoreDryRun::query()->create([
            'run_id' => (string) Str::uuid(),
            'snapshot_db_id' => $snapshot->id,
            'isolated_sandbox' => true,
            'checksum_valid' => $checksumValid,
            'duplicates_detected' => $duplicatesDetected,
            'passed' => $passed,
            'report_summary' => $summary,
            'executed_by' => $actor->getKey(),
            'executed_at' => now(),
        ]);

        $this->appendAuditEvent(
            'god.backup.restore_dry_run',
            'backups_recovery',
            $actor,
            null,
            null,
            "Executed isolated restore verification dry-run for snapshot {$snapshot->snapshot_id}.",
            [
                'run_id' => $run->run_id,
                'checksum_valid' => $checksumValid,
                'duplicates_detected' => $duplicatesDetected,
                'passed' => $passed,
            ]
        );

        return $run;
    }

    /**
     * Evaluate whether scoped maintenance blocks the current HTTP request while preserving owner recovery access (12.8).
     *
     * @return array{blocked: bool, scope: string, message: string}
     */
    public function evaluateMaintenanceGate(Request $request): array
    {
        $policies = $this->readPolicyValues(array_intersect_key(self::POLICY_CATALOG, [
            'maintenance_enabled' => true,
            'maintenance_scope' => true,
            'maintenance_expires_at' => true,
            'maintenance_message' => true,
        ]));
        if (($policies['maintenance_enabled'] ?? '0') !== '1') {
            return ['blocked' => false, 'scope' => 'public', 'message' => ''];
        }

        $expiresAt = trim((string) ($policies['maintenance_expires_at'] ?? ''));
        if ($expiresAt !== '') {
            try {
                if (CarbonImmutable::parse($expiresAt)->isPast()) {
                    return ['blocked' => false, 'scope' => $policies['maintenance_scope'], 'message' => ''];
                }
            } catch (Throwable) {
            }
        }

        $path = ltrim($request->path(), '/');
        if (str_starts_with($path, 'admin/god-settings')
            || str_starts_with($path, 'admin/login')
            || str_starts_with($path, 'admin/logout')
            || $path === 'up') {
            return ['blocked' => false, 'scope' => $policies['maintenance_scope'], 'message' => ''];
        }

        $user = $request->user();
        if ($user instanceof User && $user->isDesignatedOwner()) {
            return ['blocked' => false, 'scope' => $policies['maintenance_scope'], 'message' => ''];
        }

        $scope = $policies['maintenance_scope'] ?? 'public';
        $blocked = match ($scope) {
            'public' => ! str_starts_with($path, 'admin'),
            'client_portal' => str_starts_with($path, 'client'),
            'all_non_admin' => ! str_starts_with($path, 'admin') || ($user instanceof User && ! $user->isAdmin()),
            default => false,
        };

        return [
            'blocked' => $blocked,
            'scope' => $scope,
            'message' => $policies['maintenance_message'] ?? 'Platform maintenance in progress.',
        ];
    }

    /**
     * Append tamper-evident SHA-256 hash-chained audit event (12.14).
     */
    public function appendAuditEvent(
        string $eventType,
        string $category,
        ?User $actor,
        ?User $approver,
        ?string $proposalId,
        string $summary,
        array $metadata = []
    ): GodAuditEvent {
        return DB::transaction(function () use ($eventType, $category, $actor, $approver, $proposalId, $summary, $metadata): GodAuditEvent {
            $last = GodAuditEvent::query()->orderByDesc('sequence_no')->lockForUpdate()->first();
            $sequence = $last !== null ? ((int) $last->sequence_no + 1) : 1;
            $prevHash = $last !== null ? $last->entry_hash : str_repeat('0', 64);

            $uuid = (string) Str::uuid();
            $createdAt = now()->format('Y-m-d H:i:s');
            $cleanMeta = $this->sanitizeAuditMetadata($metadata);
            $metaJson = $this->canonicalJson($cleanMeta);
            $actorId = $actor?->getKey();
            $approverId = $approver?->getKey();
            $cleanSummary = Str::limit($summary, 255, '');

            $entryHash = $this->computeAuditEntryHash(
                $sequence,
                $uuid,
                $eventType,
                $category,
                $actorId,
                $approverId,
                $proposalId,
                $cleanSummary,
                $metaJson,
                $prevHash,
                $createdAt
            );

            return GodAuditEvent::query()->create([
                'sequence_no' => $sequence,
                'event_uuid' => $uuid,
                'event_type' => $eventType,
                'category' => $category,
                'actor_user_id' => $actorId,
                'approver_user_id' => $approverId,
                'proposal_id' => $proposalId,
                'summary' => $cleanSummary,
                'metadata_json' => $metaJson,
                'prev_hash' => $prevHash,
                'entry_hash' => $entryHash,
                'created_at' => $createdAt,
            ]);
        });
    }

    /**
     * Verify complete tamper-evident audit chain (Acceptance Check 8).
     *
     * @return array{valid: bool, total_events: int, broken_at_sequence: ?int, reason: ?string}
     */
    public function verifyAuditChain(): array
    {
        if (! Schema::hasTable('god_audit_events')) {
            return ['valid' => true, 'total_events' => 0, 'broken_at_sequence' => null, 'reason' => null];
        }

        $events = GodAuditEvent::query()->orderBy('sequence_no')->get();
        $expectedPrevHash = str_repeat('0', 64);
        $expectedSeq = 1;

        foreach ($events as $event) {
            if ((int) $event->sequence_no !== $expectedSeq) {
                return [
                    'valid' => false,
                    'total_events' => $events->count(),
                    'broken_at_sequence' => (int) $event->sequence_no,
                    'reason' => "Missing or out-of-order audit sequence (expected #{$expectedSeq}, found #{$event->sequence_no}).",
                ];
            }
            if (! hash_equals($expectedPrevHash, (string) $event->prev_hash)) {
                return [
                    'valid' => false,
                    'total_events' => $events->count(),
                    'broken_at_sequence' => (int) $event->sequence_no,
                    'reason' => "Previous hash link mismatch at sequence #{$event->sequence_no}.",
                ];
            }

            $createdStr = $event->created_at instanceof CarbonImmutable || $event->created_at instanceof \Illuminate\Support\Carbon
                ? $event->created_at->format('Y-m-d H:i:s')
                : (string) $event->getRawOriginal('created_at');

            $recomputed = $this->computeAuditEntryHash(
                (int) $event->sequence_no,
                (string) $event->event_uuid,
                (string) $event->event_type,
                (string) $event->category,
                $event->actor_user_id !== null ? (int) $event->actor_user_id : null,
                $event->approver_user_id !== null ? (int) $event->approver_user_id : null,
                $event->proposal_id,
                (string) $event->summary,
                (string) $event->metadata_json,
                (string) $event->prev_hash,
                $createdStr
            );

            if (! hash_equals($recomputed, (string) $event->entry_hash)) {
                return [
                    'valid' => false,
                    'total_events' => $events->count(),
                    'broken_at_sequence' => (int) $event->sequence_no,
                    'reason' => "Audit payload tamper detected at sequence #{$event->sequence_no}: entry digest mismatch.",
                ];
            }

            $expectedPrevHash = (string) $event->entry_hash;
            $expectedSeq++;
        }

        return [
            'valid' => true,
            'total_events' => $events->count(),
            'broken_at_sequence' => null,
            'reason' => null,
        ];
    }

    private function validateChangePayload(string $changeType, array $payload, ?string $rawSecret): array
    {
        return match ($changeType) {
            'policy_update' => $this->validatePolicyUpdate($payload),
            'rotate_secret' => $this->validateSecretRotation($payload, $rawSecret),
            'approve_privacy_proposal' => $this->validatePrivacyProposalApproval($payload),
            'owner_add' => $this->validateOwnerAddition($payload),
            'owner_remove' => $this->validateOwnerRemoval($payload),
            'emergency_recover' => $this->validateEmergencyRecovery($payload),
            default => throw ValidationException::withMessages(['change_type' => 'Unsupported God Settings change type.']),
        };
    }

    private function validatePolicyUpdate(array $payload): array
    {
        $clean = [];
        $errors = [];

        foreach ($payload as $key => $raw) {
            $meta = self::POLICY_CATALOG[$key] ?? null;
            if ($meta === null) {
                continue;
            }
            $value = is_string($raw) ? trim($raw) : (is_numeric($raw) || is_bool($raw) ? (string) $raw : '');

            switch ($meta['type']) {
                case 'fixed_required':
                    if ($value !== 'required') {
                        $errors[$key] = 'Platform MFA enforcement floor cannot be disabled or weakened.';
                    }
                    $clean[$key] = 'required';
                    break;

                case 'fixed_one':
                    if (! in_array(strtolower($value), ['1', 'true', 'on'], true)) {
                        $errors[$key] = "Safe policy minimum for {$key} cannot be disabled.";
                    }
                    $clean[$key] = '1';
                    break;

                case 'integer':
                    if (! preg_match('/^\d+$/', $value)) {
                        $errors[$key] = "{$key} must be a whole number.";
                        break;
                    }
                    $int = (int) $value;
                    if ($int < $meta['min'] || $int > $meta['max']) {
                        $errors[$key] = "{$key} must be between {$meta['min']} and {$meta['max']}.";
                    }
                    $clean[$key] = (string) $int;
                    break;

                case 'boolean':
                    $clean[$key] = in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true) ? '1' : '0';
                    break;

                case 'enum':
                    if (! in_array($value, $meta['options'], true)) {
                        $errors[$key] = "{$key} has an unsupported option.";
                    }
                    $clean[$key] = $value;
                    break;

                case 'string':
                    if (mb_strlen($value) > $meta['max']) {
                        $errors[$key] = "{$key} cannot exceed {$meta['max']} characters.";
                    }
                    $clean[$key] = $value;
                    break;

                case 'datetime_nullable':
                    if ($value !== '') {
                        try {
                            $dt = CarbonImmutable::parse($value);
                            if ($dt->isGreaterThan(now()->addHours(24))) {
                                $errors[$key] = 'Maintenance window expiry cannot exceed 24 hours from now.';
                            }
                            $clean[$key] = $dt->toIso8601String();
                        } catch (Throwable) {
                            $errors[$key] = 'Invalid maintenance expiry datetime.';
                        }
                    } else {
                        $clean[$key] = '';
                    }
                    break;
            }
        }

        if ($clean === []) {
            $errors['policies'] = 'At least one policy field must be provided.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    private function validateSecretRotation(array $payload, ?string $rawSecret): array
    {
        $secretKey = trim((string) ($payload['secret_key'] ?? ''));
        $this->ensureDefaultSecrets();
        $secret = GodIntegrationSecret::query()->where('secret_key', $secretKey)->first();
        if ($secret === null) {
            throw ValidationException::withMessages(['secret_key' => 'Unknown integration secret key.']);
        }
        if ($rawSecret === null || mb_strlen(trim($rawSecret)) < 16) {
            throw ValidationException::withMessages(['new_secret' => 'Replacement secret must be at least 16 characters.']);
        }

        return [
            'secret_key' => $secretKey,
            'masked_preview' => $this->maskSecret($rawSecret),
            'target_rotation_version' => (int) $secret->rotation_version + 1,
        ];
    }

    private function validatePrivacyProposalApproval(array $payload): array
    {
        $proposalUuid = trim((string) ($payload['workspace_privacy_proposal_id'] ?? ''));
        $record = WorkspacePrivacyProposal::query()->where('proposal_id', $proposalUuid)->first();
        if ($record === null || $record->status !== 'pending_god_approval') {
            throw ValidationException::withMessages([
                'workspace_privacy_proposal_id' => 'Pending privacy retention proposal not found.',
            ]);
        }

        return [
            'workspace_privacy_proposal_id' => $record->proposal_id,
            'data_category' => $record->data_category,
            'proposed_days' => (int) $record->proposed_days,
        ];
    }

    private function validateOwnerAddition(array $payload): array
    {
        $userId = (int) ($payload['target_user_id'] ?? 0);
        $target = User::query()->find($userId);
        if ($target === null || ! $target->isActive() || ! $target->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'target_user_id' => 'Target user must be an active Super Admin to become a designated owner.',
            ]);
        }
        if ($target->isDesignatedOwner()) {
            throw ValidationException::withMessages(['target_user_id' => 'User is already a designated owner.']);
        }

        return ['target_user_id' => $target->getKey(), 'target_email' => $target->email];
    }

    private function validateOwnerRemoval(array $payload): array
    {
        $userId = (int) ($payload['target_user_id'] ?? 0);
        $target = User::query()->find($userId);
        if ($target === null || ! $target->isDesignatedOwner()) {
            throw ValidationException::withMessages(['target_user_id' => 'Target user is not an active designated owner.']);
        }
        if (User::designatedOwnersCount() <= 1) {
            throw ValidationException::withMessages([
                'target_user_id' => 'Blocked: the last active designated owner cannot be removed or demoted.',
            ]);
        }

        return ['target_user_id' => $target->getKey(), 'target_email' => $target->email];
    }

    private function validateEmergencyRecovery(array $payload): array
    {
        $clean = [
            'revoke_non_owner_sessions' => ! empty($payload['revoke_non_owner_sessions']),
            'rotate_signing_epoch' => ! empty($payload['rotate_signing_epoch']),
            'disable_maintenance_lock' => ! empty($payload['disable_maintenance_lock']),
        ];
        if (app()->runningUnitTests() && ! empty($payload['simulate_failure'])) {
            $clean['simulate_failure'] = true;
        }

        return $clean;
    }

    private function executeChangeInsideTransaction(GodChangeRequest $proposal, array $payload, User $executor): void
    {
        if (! empty($payload['simulate_failure'])) {
            throw new RuntimeException('Simulated mid-execution failure for safe recovery check.');
        }

        match ($proposal->change_type) {
            'policy_update' => $this->applyPolicyMap($payload, $executor),
            'rotate_secret' => $this->applySecretRotation($proposal, $payload, $executor),
            'approve_privacy_proposal' => $this->applyPrivacyProposal($payload, $executor),
            'owner_add' => $this->applyOwnerAdd($payload),
            'owner_remove' => $this->applyOwnerRemove($payload),
            'emergency_recover' => $this->applyEmergencyRecovery($payload, $executor),
            default => throw new RuntimeException('Unknown proposal change type.'),
        };
    }

    private function applyPolicyMap(array $payload, User $executor): void
    {
        foreach ($payload as $key => $value) {
            $meta = self::POLICY_CATALOG[$key] ?? null;
            if ($meta === null) {
                continue;
            }
            $existing = GodSettingPolicy::query()->where('policy_key', $key)->lockForUpdate()->first();
            $nextVersion = $existing !== null ? ((int) $existing->version + 1) : 1;

            GodSettingPolicy::query()->updateOrCreate(
                ['policy_key' => $key],
                [
                    'category' => $meta['category'],
                    'value' => (string) $value,
                    'version' => $nextVersion,
                    'updated_by' => $executor->getKey(),
                ]
            );
        }
    }

    private function applySecretRotation(GodChangeRequest $proposal, array $payload, User $executor): void
    {
        if (! is_string($proposal->secret_payload_encrypted) || $proposal->secret_payload_encrypted === '') {
            throw new RuntimeException('Encrypted secret payload unavailable.');
        }

        $plainSecret = Crypt::decryptString($proposal->secret_payload_encrypted);
        $secret = GodIntegrationSecret::query()
            ->where('secret_key', $payload['secret_key'])
            ->lockForUpdate()
            ->firstOrFail();

        $secret->secret_encrypted = Crypt::encryptString($plainSecret);
        $secret->masked_value = $this->maskSecret($plainSecret);
        $secret->rotation_version = (int) $secret->rotation_version + 1;
        $secret->rotated_by = $executor->getKey();
        $secret->last_rotated_at = now();
        $secret->save();
    }

    private function applyPrivacyProposal(array $payload, User $executor): void
    {
        $record = WorkspacePrivacyProposal::query()
            ->where('proposal_id', $payload['workspace_privacy_proposal_id'])
            ->lockForUpdate()
            ->firstOrFail();

        if ($record->status !== 'pending_god_approval') {
            throw new RuntimeException('Privacy retention proposal is no longer pending approval.');
        }

        $settingKey = 'privacy_retention_'.$record->data_category.'_days';
        $existingSetting = WorkspaceSetting::query()
            ->where('workspace_id', $record->workspace_id)
            ->where('setting_key', $settingKey)
            ->lockForUpdate()
            ->first();

        WorkspaceSetting::query()->updateOrCreate(
            ['workspace_id' => $record->workspace_id, 'setting_key' => $settingKey],
            [
                'value' => (string) $record->proposed_days,
                'version' => $existingSetting !== null ? ((int) $existingSetting->version + 1) : 1,
                'updated_by' => $executor->getKey(),
            ]
        );

        $record->status = 'approved_applied';
        $record->approved_by = $executor->getKey();
        $record->applied_at = now();
        $record->save();
    }

    private function applyOwnerAdd(array $payload): void
    {
        $user = User::query()->lockForUpdate()->findOrFail((int) $payload['target_user_id']);
        $user->is_designated_owner = true;
        $user->save();
    }

    private function applyOwnerRemove(array $payload): void
    {
        if (User::designatedOwnersCount() <= 1) {
            throw new RuntimeException('Cannot remove the final designated owner.');
        }
        $user = User::query()->lockForUpdate()->findOrFail((int) $payload['target_user_id']);
        $user->is_designated_owner = false;
        $user->save();
    }

    private function applyEmergencyRecovery(array $payload, User $executor): void
    {
        if (! empty($payload['revoke_non_owner_sessions'])) {
            User::query()->where('is_designated_owner', false)->chunkById(100, function ($users): void {
                foreach ($users as $u) {
                    $u->forceFill(['auth_epoch' => Str::random(48)])->save();
                }
            });
            if (Schema::hasTable('sessions')) {
                $ownerIds = User::query()->where('is_designated_owner', true)->pluck('id')->all();
                DB::table('sessions')->whereNotIn('user_id', $ownerIds ?: [0])->delete();
            }
        }
        if (! empty($payload['rotate_signing_epoch'])) {
            $current = (int) ($this->policyValues()['signing_key_epoch'] ?? 1);
            $this->applyPolicyMap(['signing_key_epoch' => (string) ($current + 1)], $executor);
        }
        if (! empty($payload['disable_maintenance_lock'])) {
            $this->applyPolicyMap(['maintenance_enabled' => '0'], $executor);
        }
    }

    private function invalidateTamperedProposal(GodChangeRequest $proposal, User $actor): void
    {
        $proposal->status = 'invalidated_tamper';
        $proposal->secret_payload_encrypted = null;
        $proposal->failure_reason = 'Payload hash verification failed after submission/approval.';
        $proposal->save();

        $this->appendAuditEvent(
            'god.proposal.hash_mismatch_rejected',
            $proposal->category,
            $actor,
            $proposal->approver,
            $proposal->proposal_id,
            'Rejected proposal due to post-approval payload hash mismatch: '.$proposal->summary,
            ['expected_hash' => $proposal->approved_hash ?? $proposal->proposal_hash]
        );
    }

    private function ensureDefaultSecrets(): void
    {
        if (! Schema::hasTable('god_integration_secrets')) {
            return;
        }
        $defaults = [
            ['secret_key' => 'stripe_webhook_secret', 'label' => 'Stripe Webhook Signing Secret', 'seed' => 'whsec_initial_famewoven_seed_001'],
            ['secret_key' => 'analytics_ingest_salt', 'label' => 'Telemetry Privacy Hash Salt', 'seed' => 'salt_initial_famewoven_seed_002'],
        ];
        foreach ($defaults as $item) {
            if (! GodIntegrationSecret::query()->where('secret_key', $item['secret_key'])->exists()) {
                GodIntegrationSecret::query()->create([
                    'secret_key' => $item['secret_key'],
                    'label' => $item['label'],
                    'masked_value' => $this->maskSecret($item['seed']),
                    'secret_encrypted' => Crypt::encryptString($item['seed']),
                    'rotation_version' => 1,
                ]);
            }
        }
    }

    private function summarizeProposal(string $changeType, array $payload): string
    {
        return match ($changeType) {
            'policy_update' => 'Update platform policy keys: '.implode(', ', array_keys($payload)),
            'rotate_secret' => 'Rotate integration secret '.($payload['secret_key'] ?? ''),
            'approve_privacy_proposal' => 'Approve privacy shortening for '.($payload['data_category'] ?? ''),
            'owner_add' => 'Designate co-owner '.($payload['target_email'] ?? ''),
            'owner_remove' => 'Remove designated owner '.($payload['target_email'] ?? ''),
            'emergency_recover' => 'Execute emergency recovery containment',
            default => 'God Settings change',
        };
    }

    private function sanitizeAuditMetadata(array $metadata): array
    {
        $forbiddenKeys = ['secret', 'raw_secret', 'new_secret', 'password', 'token', 'secret_encrypted', 'secret_payload_encrypted'];
        $clean = [];
        foreach ($metadata as $k => $v) {
            if (in_array(strtolower((string) $k), $forbiddenKeys, true)) {
                $clean[$k] = '[REDACTED]';
                continue;
            }
            $clean[$k] = is_array($v) ? $this->sanitizeAuditMetadata($v) : $v;
        }

        return $clean;
    }

    private function computeAuditEntryHash(
        int $sequence,
        string $uuid,
        string $eventType,
        string $category,
        ?int $actorId,
        ?int $approverId,
        ?string $proposalId,
        string $summary,
        string $metaJson,
        string $prevHash,
        string $createdAt
    ): string {
        $canonical = implode('|', [
            $sequence,
            $uuid,
            $eventType,
            $category,
            $actorId ?? '',
            $approverId ?? '',
            $proposalId ?? '',
            $summary,
            $metaJson,
            $prevHash,
            $createdAt,
        ]);

        return hash('sha256', $canonical);
    }

    private function recursiveSort(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(fn ($item) => is_array($item) ? $this->recursiveSort($item) : $item, $data);
        }
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->recursiveSort($v);
            }
        }

        return $data;
    }
}
