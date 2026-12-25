<?php

namespace Tests\Feature;

use App\Models\GodAuditEvent;
use App\Models\GodBackupSnapshot;
use App\Models\GodChangeRequest;
use App\Models\GodIntegrationSecret;
use App\Models\User;
use App\Models\Workspace;
use App\Services\GeneralSettingsService;
use App\Services\GodSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GodSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, bool $owner = false): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
            'is_designated_owner' => $owner,
            'password' => 'OwnerSecret!234',
        ]);
    }

    private function unlockGodSession(User $owner): void
    {
        $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.reauth.verify'), [
                'password' => 'OwnerSecret!234',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'reauthenticated');
    }

    public function test_ordinary_admin_and_non_owner_super_admin_receive_403_on_god_settings(): void
    {
        $ordinaryAdmin = $this->makeUser(User::ROLE_ADMIN, false);
        $nonOwnerSuper = $this->makeUser(User::ROLE_SUPER_ADMIN, false);

        foreach ([$ordinaryAdmin, $nonOwnerSuper] as $user) {
            $this->actingAsWithMfa($user)
                ->get(route('admin.god-settings.index'))
                ->assertForbidden();

            $this->actingAsWithMfa($user)
                ->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'OwnerSecret!234'])
                ->assertForbidden();

            $this->actingAsWithMfa($user)
                ->postJson(route('admin.god-settings.propose'), [
                    'category' => 'platform_security',
                    'change_type' => 'policy_update',
                    'payload' => ['lockout_threshold' => '4'],
                    'reason' => 'Unauthorized escalation check',
                ])
                ->assertForbidden();
        }
    }

    public function test_owner_access_requires_fresh_password_reauthentication_within_five_minutes(): void
    {
        $owner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);

        // No fresh reauth -> redirect to reauth / 423 JSON
        $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.index'))
            ->assertRedirect(route('admin.god-settings.reauth'));

        $this->actingAsWithMfa($owner)
            ->getJson(route('admin.god-settings.index'))
            ->assertStatus(423)
            ->assertJsonPath('requires_reauth', true);

        // Wrong password rejected
        $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'WrongPassword'])
            ->assertStatus(422);

        // Valid password unlocks
        $this->unlockGodSession($owner);
        $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.index'))
            ->assertOk()
            ->assertSee('God Settings');

        // Expired reauth (> 5m) re-locks
        $this->actingAsWithMfa($owner)
            ->withSession([
                'god_reauth' => [
                    'user_id' => $owner->id,
                    'verified_at' => now()->subSeconds(305)->timestamp,
                ],
            ])
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'platform_security',
                'change_type' => 'policy_update',
                'payload' => ['lockout_threshold' => '4'],
                'reason' => 'Expired check',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(423);
    }

    public function test_dual_owner_proposal_hash_lock_blocks_tampered_apply_and_enforces_safe_minimums(): void
    {
        $ownerA = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $ownerB = $this->makeUser(User::ROLE_SUPER_ADMIN, true);

        // Non-disableable minimums rejected
        $this->unlockGodSession($ownerA);
        $this->actingAsWithMfa($ownerA)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'platform_security',
                'change_type' => 'policy_update',
                'payload' => [
                    'mfa_enforcement_floor' => 'optional',
                    'password_min_length' => '6',
                ],
                'reason' => 'Attempt weakening',
            ])
            ->assertStatus(422);

        // Owner A creates valid proposal (dual-owner mode)
        $res = $this->actingAsWithMfa($ownerA)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'platform_security',
                'change_type' => 'policy_update',
                'payload' => ['max_session_lifetime_minutes' => '240'],
                'reason' => 'Tighten idle timeout',
            ])
            ->assertStatus(201)
            ->json('proposal');

        $proposalId = $res['proposal_id'];
        $this->assertSame('pending_approval', $res['status']);
        $this->assertSame('dual_owner', $res['approval_mode']);

        // Owner A cannot self-approve
        $this->actingAsWithMfa($ownerA)
            ->postJson(route('admin.god-settings.proposals.approve', $proposalId))
            ->assertStatus(422);

        // Owner B approves (without applying yet so we can test post-approval payload mutation)
        $this->unlockGodSession($ownerB);
        $this->actingAsWithMfa($ownerB)
            ->postJson(route('admin.god-settings.proposals.approve', $proposalId), ['apply_now' => false])
            ->assertOk()
            ->assertJsonPath('proposal.status', 'approved');

        // Mutate payload post-approval directly in DB
        GodChangeRequest::query()
            ->where('proposal_id', $proposalId)
            ->update(['payload_json' => '{"max_session_lifetime_minutes":"1440"}']);

        // Apply must detect hash mismatch, invalidate, and keep existing policy untouched
        $this->actingAsWithMfa($ownerB)
            ->postJson(route('admin.god-settings.proposals.apply', $proposalId))
            ->assertStatus(422);

        $this->assertDatabaseHas('god_change_requests', [
            'proposal_id' => $proposalId,
            'status' => 'invalidated_tamper',
        ]);
        $this->assertSame('480', app(GodSettingsService::class)->policyValues()['max_session_lifetime_minutes']);
    }

    public function test_last_designated_owner_cannot_be_removed(): void
    {
        $soleOwner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $this->unlockGodSession($soleOwner);

        $this->actingAsWithMfa($soleOwner)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'owner_succession_emergency',
                'change_type' => 'owner_remove',
                'payload' => ['target_user_id' => $soleOwner->id],
                'reason' => 'Attempt removing sole owner',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(422);

        $this->assertTrue($soleOwner->fresh()->isDesignatedOwner());
        $this->assertSame(1, User::designatedOwnersCount());
    }

    public function test_secret_rotation_masks_secrets_and_never_exposes_raw_value_in_logs_or_exports(): void
    {
        $owner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $this->unlockGodSession($owner);

        $rawSecret = 'whsec_famewoven_production_top_secret_9876';

        $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'integrations_secrets',
                'change_type' => 'rotate_secret',
                'payload' => ['secret_key' => 'stripe_webhook_secret'],
                'new_secret' => $rawSecret,
                'reason' => 'Quarterly key rotation',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('proposal.status', 'applied')
            ->assertDontSee($rawSecret);

        $stored = GodIntegrationSecret::query()->where('secret_key', 'stripe_webhook_secret')->firstOrFail();
        $this->assertSame('whse••••9876', $stored->masked_value);
        $this->assertSame(2, $stored->rotation_version);

        // UI & CSV Audit Export must never reveal raw secret
        $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.index'))
            ->assertOk()
            ->assertSee('whse••••9876')
            ->assertDontSee($rawSecret);

        $export = $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.audit.export'))
            ->assertOk();

        $this->assertStringNotContainsString($rawSecret, $export->streamedContent());
        foreach (GodAuditEvent::all() as $event) {
            $this->assertStringNotContainsString($rawSecret, $event->metadata_json);
            $this->assertStringNotContainsString($rawSecret, $event->summary);
        }
    }

    public function test_failed_change_enters_recoverable_state_and_scoped_maintenance_preserves_owner_access(): void
    {
        $owner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $this->unlockGodSession($owner);

        // Simulated mid-execution failure enters failed_recoverable cleanly
        $failed = $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'platform_security',
                'change_type' => 'emergency_recover',
                'payload' => ['revoke_non_owner_sessions' => true, 'simulate_failure' => true],
                'reason' => 'Test failure containment',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(201)
            ->json('proposal');

        $this->assertSame('failed_recoverable', $failed['status']);
        $this->assertNotEmpty($failed['failure_reason']);

        // Enable public maintenance mode -> public `/` blocked (503), owner `/admin/god-settings` still 200
        $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'feature_flags_maintenance',
                'change_type' => 'policy_update',
                'payload' => [
                    'maintenance_enabled' => '1',
                    'maintenance_scope' => 'public',
                    'maintenance_message' => 'Upgrading edge nodes cleanly.',
                ],
                'reason' => 'Planned maintenance window',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('proposal.status', 'applied');

        // Guest hitting public home receives 503
        auth()->logout();
        $this->get('/')->assertStatus(503)->assertSee('Upgrading edge nodes cleanly.');

        // Designated owner can still access God Settings recovery route
        $this->unlockGodSession($owner);
        $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.index'))
            ->assertOk();
    }

    public function test_restore_dry_run_verifies_snapshot_without_duplicating_invoices_or_payments(): void
    {
        $owner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $wsId = Workspace::defaultId();

        $invoiceId = DB::table('invoices')->insertGetId([
            'workspace_id' => $wsId,
            'user_id' => $owner->id,
            'invoice_number' => 'INV-BACKUP-101',
            'status' => 'paid',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-11-15',
            'client_name' => 'Snapshot Client',
            'currency' => 'USD',
            'subtotal' => 500.00,
            'total' => 500.00,
            'paid_amount' => 500.00,
            'balance_due' => 0.00,
            'issued_at' => now(),
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_payments')->insert([
            'invoice_id' => $invoiceId,
            'recorded_by' => $owner->id,
            'amount' => 500.00,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'PAY-REF-9001',
            'payment_date' => '2026-11-05',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->unlockGodSession($owner);
        $snapshot = $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.snapshots.store'), ['label' => 'Pre-upgrade snapshot'])
            ->assertStatus(201)
            ->json('snapshot');

        $dryRun = $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.snapshots.dry-run', $snapshot['snapshot_id']))
            ->assertOk()
            ->json('dry_run');

        $this->assertTrue($dryRun['passed']);
        $this->assertTrue($dryRun['checksum_valid']);
        $this->assertFalse($dryRun['duplicates_detected']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_payments', 1);
    }

    public function test_tampering_with_audit_event_triggers_unmistakable_tamper_alert(): void
    {
        $owner = $this->makeUser(User::ROLE_SUPER_ADMIN, true);
        $this->unlockGodSession($owner);

        // Ensure at least 2 chained events exist
        app(GeneralSettingsService::class)->proposeRetentionChange($owner, 'traffic_events', 60, 'Prepare test retention proposal');
        $pending = DB::table('workspace_privacy_proposals')->first();
        $this->actingAsWithMfa($owner)
            ->postJson(route('admin.god-settings.propose'), [
                'category' => 'retention_compliance',
                'change_type' => 'approve_privacy_proposal',
                'payload' => ['workspace_privacy_proposal_id' => $pending->proposal_id],
                'reason' => 'Approve privacy proposal safely',
                'sole_owner_confirmed' => true,
            ])
            ->assertStatus(201);

        $service = app(GodSettingsService::class);
        $this->assertTrue($service->verifyAuditChain()['valid']);

        // Direct DB tamper of sequence #1 summary
        DB::table('god_audit_events')->where('sequence_no', 1)->update(['summary' => 'Tampered forged summary']);

        $integrity = $service->verifyAuditChain();
        $this->assertFalse($integrity['valid']);
        $this->assertSame(1, $integrity['broken_at_sequence']);

        $this->actingAsWithMfa($owner)
            ->get(route('admin.god-settings.index'))
            ->assertOk()
            ->assertSee('TAMPER ALERT');
    }
}
