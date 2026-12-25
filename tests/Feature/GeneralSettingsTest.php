<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AnalyticsRightsRequest;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Models\WorkspaceConnection;
use App\Models\WorkspacePrivacyProposal;
use App\Models\WorkspaceSetting;
use App\Models\WorkspaceSettingRevision;
use App\Services\GeneralSettingsService;
use App\Support\InvoiceDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_and_workspace_use_english(): void
    {
        $this->assertSame('en', app()->getLocale());
        $this->assertSame('en', config('app.fallback_locale'));
        $settings = GeneralSettingsService::CATALOG['locale_code'];
        $this->assertSame('en-US', $settings['default']);
        $this->assertSame(['en-US', 'en-GB'], $settings['options']);

        $service = app(GeneralSettingsService::class);
        $stored = WorkspaceSetting::updateOrCreate(
            ['workspace_id' => $service->workspaceId(), 'setting_key' => 'locale_code'],
            ['value' => 'unsupported', 'version' => 1]
        );
        $this->assertSame('en-US', $service->get('locale_code'));
        $this->assertSame('en-US', $service->values()['locale_code']);
        $stored->update(['value' => 'en-GB']);
        $this->assertSame('en-GB', $service->get('locale_code'));
    }

    private function makeStaff(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function test_unauthorized_staff_cannot_access_or_mutate_general_settings(): void
    {
        $editor = $this->makeStaff(User::ROLE_EDITOR);
        $viewer = $this->makeStaff(User::ROLE_VIEWER);
        $admin = $this->makeStaff(User::ROLE_ADMIN);

        foreach ([$editor, $viewer] as $user) {
            $this->actingAsWithMfa($user)
                ->get(route('admin.settings.index'))
                ->assertForbidden();

            $this->actingAsWithMfa($user)
                ->patchJson(route('admin.settings.update'), [
                    'settings' => ['brand_display_name' => 'Hijacked'],
                ])
                ->assertForbidden();

            $this->actingAsWithMfa($user)
                ->post(route('admin.settings.privacy.propose'), [
                    'data_category' => 'traffic_events',
                    'proposed_days' => 45,
                    'reason' => 'Bypass test',
                ])
                ->assertForbidden();
        }

        $this->actingAsWithMfa($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('General Settings Register');
    }

    public function test_concurrent_edits_detect_revision_mismatch_with_409_and_preserve_non_conflicting_edits(): void
    {
        $adminA = $this->makeStaff(User::ROLE_ADMIN);
        $adminB = $this->makeStaff(User::ROLE_ADMIN);

        // Admin A updates brand_display_name from v0 -> v1
        $this->actingAsWithMfa($adminA)
            ->patchJson(route('admin.settings.update'), [
                'settings' => ['brand_display_name' => 'FameWoven Alpha'],
                'expected_versions' => ['brand_display_name' => 0],
                'reason' => 'Admin A rename',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'saved');

        // Admin B loaded v0 and edits both brand_display_name (stale) & support_email (fresh v0)
        $conflictResponse = $this->actingAsWithMfa($adminB)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'brand_display_name' => 'FameWoven Beta',
                    'support_email' => 'concierge@famewoven.com',
                ],
                'expected_versions' => [
                    'brand_display_name' => 0,
                    'support_email' => 0,
                ],
                'reason' => 'Admin B concurrent edit',
            ]);

        $conflictResponse->assertStatus(409)
            ->assertJsonPath('status', 'conflict')
            ->assertJsonPath('conflicts.0.key', 'brand_display_name')
            ->assertJsonPath('conflicts.0.current_value', 'FameWoven Alpha')
            ->assertJsonPath('conflicts.0.proposed_value', 'FameWoven Beta')
            ->assertJsonPath('preserved_edits.support_email', 'concierge@famewoven.com');

        // Admin A's saved value was NOT silently overwritten
        $this->assertSame('FameWoven Alpha', app(GeneralSettingsService::class)->get('brand_display_name'));
    }

    public function test_org_address_and_invoice_defaults_affect_future_drafts_only_leaving_issued_invoices_untouched(): void
    {
        $admin = $this->makeStaff(User::ROLE_SUPER_ADMIN);
        $wsId = Workspace::defaultId();

        $issuedInvoiceId = DB::table('invoices')->insertGetId([
            'workspace_id' => $wsId,
            'user_id' => $admin->id,
            'invoice_number' => 'INV-2026-0001',
            'status' => 'issued',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-11-15',
            'client_name' => 'Acme Creator',
            'currency' => 'USD',
            'subtotal' => 1250.00,
            'total' => 1250.00,
            'balance_due' => 1250.00,
            'notes' => '100 Legacy Road, Austin TX',
            'payment_terms' => 'Net 7 legacy terms',
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'org_address' => '777 Market Tower, Seattle WA 98101',
                    'invoice_default_terms' => 'Net 45 institutional settlement.',
                    'invoice_footer_text' => 'Remit via ACH.',
                    'invoice_default_currency' => 'EUR',
                ],
                'confirm_high_impact' => true,
                'reason' => 'HQ relocation',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'saved');

        $draftId = InvoiceDrafts::create($wsId, $admin->id, (string) Str::uuid());
        $draftRow = DB::table('invoice_drafts')->where('id', $draftId)->first();
        $draftDoc = json_decode($draftRow->document, true);

        $this->assertSame('Net 45 institutional settlement.', $draftDoc['terms']);
        $this->assertSame('EUR', $draftDoc['currency']);
        $this->assertStringContainsString('777 Market Tower, Seattle WA 98101', $draftDoc['notes']);

        // Existing issued invoice must remain 100% immutable
        $issued = DB::table('invoices')->where('id', $issuedInvoiceId)->first();
        $this->assertSame('Net 7 legacy terms', $issued->payment_terms);
        $this->assertSame('100 Legacy Road, Austin TX', $issued->notes);
    }

    public function test_locale_formatting_preview_does_not_mutate_stored_numeric_values_and_rejects_invalid_separators(): void
    {
        $admin = $this->makeStaff(User::ROLE_ADMIN);
        $wsId = Workspace::defaultId();

        $invoiceId = DB::table('invoices')->insertGetId([
            'workspace_id' => $wsId,
            'user_id' => $admin->id,
            'invoice_number' => 'INV-2026-0002',
            'status' => 'issued',
            'issue_date' => '2026-11-10',
            'due_date' => '2026-11-24',
            'client_name' => 'Global Client',
            'currency' => 'USD',
            'subtotal' => 1250.00,
            'total' => 1250.00,
            'balance_due' => 1250.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Identical separators rejected without changing saved settings
        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'number_thousands_separator' => ',',
                    'number_decimal_separator' => ',',
                ],
            ])
            ->assertStatus(422);

        $this->assertSame('.', app(GeneralSettingsService::class)->get('number_decimal_separator'));

        // Valid European formatting + Berlin timezone
        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'workspace_timezone' => 'Europe/Berlin',
                    'date_format' => 'd.m.Y',
                    'number_thousands_separator' => '.',
                    'number_decimal_separator' => ',',
                ],
            ])
            ->assertOk();

        $preview = $this->actingAsWithMfa($admin)
            ->postJson(route('admin.settings.preview-formatting'))
            ->assertOk()
            ->json();

        $this->assertSame('1250', $preview['raw_number']);
        $this->assertSame('1.250,00', $preview['formatted_number']);
        $this->assertSame('Europe/Berlin', $preview['timezone']);

        // Stored DB numeric total remains raw 1250.00
        $storedTotal = DB::table('invoices')->where('id', $invoiceId)->value('total');
        $this->assertEquals(1250.00, (float) $storedTotal);
    }

    public function test_disconnect_connection_stops_syncs_revokes_secret_and_preserves_pending_sync_count(): void
    {
        $admin = $this->makeStaff(User::ROLE_ADMIN);
        $service = app(GeneralSettingsService::class);
        $connections = $service->connections();
        $stripe = $connections->firstWhere('service_key', 'stripe_ledger');

        $this->assertNotNull($stripe);
        $this->assertSame('connected', $stripe->status);
        $this->assertSame(3, $stripe->pending_sync_count);

        $response = $this->actingAsWithMfa($admin)
            ->post(route('admin.settings.connections.disconnect', $stripe->id))
            ->assertRedirect();

        $stripe->refresh();
        $this->assertSame('disconnected', $stripe->status);
        $this->assertNotNull($stripe->disconnected_at);
        $this->assertNull($stripe->secret_encrypted);
        $this->assertSame('revoked', $stripe->masked_secret);
        $this->assertSame(3, $stripe->pending_sync_count);

        // Secret never appears in rendered page or activity logs
        $page = $this->actingAsWithMfa($admin)->get(route('admin.settings.index'))->assertOk();
        $page->assertSee('Pending sync queue paused (3)');
        $page->assertDontSee('placeholder-connection-token-stripe');
    }

    public function test_shortening_retention_creates_preview_preserves_holds_and_queues_god_approval(): void
    {
        $admin = $this->makeStaff(User::ROLE_ADMIN);

        DB::table('visitor_traffic')->insert([
            'ip_address' => '198.51.100.12',
            'path' => '/pricing',
            'url' => 'https://example.com/pricing',
            'visitor_id' => 'v_old_1',
            'session_id' => 's_old_1',
            'created_at' => now()->subDays(120),
            'updated_at' => now()->subDays(120),
        ]);

        AnalyticsRightsRequest::query()->create([
            'request_id' => (string) Str::uuid(),
            'request_type' => 'access',
            'identifier_hash' => hash('sha256', 'v_old_1'),
            'status' => 'pending',
            'records_affected' => 1,
            'requested_by_user_id' => $admin->id,
            'requested_at' => now(),
            'fulfilled_at' => now(),
        ]);

        $res = $this->actingAsWithMfa($admin)
            ->postJson(route('admin.settings.privacy.propose'), [
                'data_category' => 'traffic_events',
                'proposed_days' => 45,
                'reason' => 'Minimize telemetry retention per quarterly privacy review.',
            ])
            ->assertOk()
            ->json();

        $this->assertTrue($res['queued_for_god']);
        $this->assertSame(1, $res['affected_records_preview']);
        $this->assertSame(1, $res['holds_preserved']);
        $this->assertDatabaseHas('workspace_privacy_proposals', [
            'data_category' => 'traffic_events',
            'current_days' => 90,
            'proposed_days' => 45,
            'status' => 'pending_god_approval',
        ]);
        // Telemetry row still exists and active setting was not prematurely lowered
        $this->assertDatabaseCount('visitor_traffic', 1);
    }

    public function test_high_impact_preview_workflow_task_remapping_quiet_hours_and_rollback(): void
    {
        $admin = $this->makeStaff(User::ROLE_ADMIN);
        $wsId = Workspace::defaultId();

        $projectId = (string) Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $projectId,
            'workspace_id' => $wsId,
            'owner_user_id' => $admin->id,
            'created_by' => $admin->id,
            'title' => 'Workflow Migration Project',
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'proj'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $taskId = (string) Str::uuid();
        DB::table('work_tasks')->insert([
            'id' => $taskId,
            'project_id' => $projectId,
            'created_by' => $admin->id,
            'assignee_user_id' => $admin->id,
            'title' => 'Task in retiring status',
            'status' => 'backlog',
            'deadline_kind' => 'none',
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'task'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Step 1: High-impact preview gate without confirm_high_impact
        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'work_starter_states' => ['todo', 'in_progress'],
                    'work_default_status' => 'todo',
                ],
                'status_replacement_map' => ['backlog' => 'todo'],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'preview_required');

        $this->assertSame('backlog', DB::table('work_tasks')->where('id', $taskId)->value('status'));

        // Step 2: Confirm high-impact -> applies & remaps task
        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => [
                    'work_starter_states' => ['todo', 'in_progress'],
                    'work_default_status' => 'todo',
                ],
                'status_replacement_map' => ['backlog' => 'todo'],
                'confirm_high_impact' => true,
                'reason' => 'Retire backlog starter lane',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('remapped_tasks', 1);

        $this->assertSame('todo', DB::table('work_tasks')->where('id', $taskId)->value('status'));

        // Step 3: Update non-high-impact setting then roll back revision
        $this->actingAsWithMfa($admin)
            ->patchJson(route('admin.settings.update'), [
                'settings' => ['brand_display_name' => 'FameWoven Temp'],
                'reason' => 'Temporary name',
            ])
            ->assertOk();

        $rev = WorkspaceSettingRevision::query()
            ->where('setting_key', 'brand_display_name')
            ->latest('id')
            ->firstOrFail();

        $this->actingAsWithMfa($admin)
            ->postJson(route('admin.settings.rollback', $rev->revision_id))
            ->assertOk()
            ->assertJsonPath('status', 'rolled_back');

        $this->assertSame('FameWoven Studio', app(GeneralSettingsService::class)->get('brand_display_name'));
        $this->assertDatabaseHas('workspace_setting_revisions', [
            'setting_key' => 'brand_display_name',
            'is_rollback' => 1,
            'new_value' => 'FameWoven Studio',
        ]);

        // Step 4: Quiet hours suppresses routine digest at 23:00 UTC while critical bypasses
        $atNight = CarbonImmutable::create(2026, 12, 1, 23, 0, 0, 'UTC');
        $service = app(GeneralSettingsService::class);
        $this->assertFalse($service->shouldDeliverNotificationNow('routine', $atNight)['deliver_now']);
        $this->assertTrue($service->shouldDeliverNotificationNow('critical', $atNight)['deliver_now']);
        $this->assertTrue(ActivityLog::query()->where('event', 'settings.general.rolled_back')->exists());
    }
}
