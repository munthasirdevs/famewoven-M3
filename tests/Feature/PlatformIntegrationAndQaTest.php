<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Services\FinanceService;
use App\Services\OperationalMonitorService;
use App\Services\WorkspaceFileService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class PlatformIntegrationAndQaTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_failure_does_not_record_a_stored_file(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $expense = app(FinanceService::class)->createExpense($owner, ['vendor_name' => 'Test vendor', 'amount' => '25.00']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAsWithMfa($owner)->post(route('admin.files.upload'), [
            'entity_type' => 'finance_expense',
            'entity_id' => $expense->id,
            'file' => UploadedFile::fake()->createWithContent('itinerary.txt', 'Flight itinerary'),
        ])->assertStatus(503);

        $this->assertDatabaseCount('workspace_files', 0);
    }

    public function test_file_quarantine_magic_bytes_scanner_outage_and_linked_permission_gate(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => 'editor', 'status' => 'active']);

        $files = app(WorkspaceFileService::class);

        $expense = app(FinanceService::class)->createExpense($owner, ['vendor_name' => 'Test vendor', 'amount' => '25.00']);

        // 1. Valid PDF upload succeeds into private quarantine ('available')
        $validPdf = $files->uploadPrivateFile($owner, 'finance_expense', $expense->id, 'spec.pdf', 'application/pdf', "%PDF-1.4\n%Test clean PDF\n%%EOF");
        $this->assertSame('available', $validPdf->scan_status);

        // Authorized owner can download
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $validPdf->id))->assertOk();

        // Unauthorized outsider CANNOT download even knowing the exact UUID (Storage Controls / QA01 / QA13)
        $this->actingAsWithMfa($editor)->get(route('admin.files.download', $validPdf->id))->assertForbidden();

        // 2. Spoofed PDF containing executable MZ/script payload is quarantined as 'rejected' and BLOCKED (423)
        $spoofed = $files->uploadPrivateFile($owner, 'finance_expense', $expense->id, 'evil.pdf', 'application/pdf', "MZ\x90\x00<script>alert(1)</script>");
        $this->assertSame('rejected', $spoofed->scan_status);
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $spoofed->id))->assertStatus(423);

        // 3. Scanner unavailability sets 'scan_unavailable' and refuses unsafe release (Storage Controls spec L1659)
        $unscanned = $files->uploadPrivateFile($owner, 'finance_expense', $expense->id, 'pending.txt', 'text/plain', 'Hello plain text', false);
        $this->assertSame('scan_unavailable', $unscanned->scan_status);
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $unscanned->id))->assertStatus(423);

        // 4. Disallowed file extension rejected immediately
        $this->expectException(ValidationException::class);
        $files->uploadPrivateFile($owner, 'finance_expense', $expense->id, 'shell.exe', 'application/x-msdownload', 'MZ...');
    }

    public function test_operational_monitor_secret_redaction_retry_backoff_backup_drill_and_legal_pages(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $monitor = app(OperationalMonitorService::class);

        // Alert redacts bearer tokens, api_key and secrets automatically (Foundations SEC7)
        $alert = $monitor->recordAlert(
            'pdf_failure',
            'warning',
            'Worker failed temporarily',
            'Upstream failed with Bearer sk_live_secret_999 and api_key=XYZ123',
            $owner
        );
        $this->assertStringNotContainsString('sk_live_secret_999', $alert->details);
        $this->assertStringNotContainsString('XYZ123', $alert->details);
        $this->assertStringContainsString('[REDACTED]', $alert->details);

        // Progressive retry backoff escalates to retry_exhausted at retry 3
        $a1 = $monitor->advanceRetryWithBackoff($alert->id);
        $this->assertSame(1, (int) $a1->retry_count);
        $a2 = $monitor->advanceRetryWithBackoff($alert->id);
        $this->assertSame(2, (int) $a2->retry_count);
        $a3 = $monitor->advanceRetryWithBackoff($alert->id);
        $this->assertSame('retry_exhausted', $a3->category);
        $this->assertSame('critical', $a3->severity);

        // Backup verification & Runbook + Public Legal Privacy / Terms dark WCAG routes
        $this->actingAsWithMfa($owner)
            ->post(route('admin.governance.backups.verify'), [
                'backup_label' => 'QA-Backup-01',
                'scope_summary' => 'All workspace tables + quarantine + RBAC',
                'storage_location' => 'vault-eu/test',
                'restore_tested' => true,
                'rto_seconds' => 42,
            ])
            ->assertRedirect();

        $this->assertSame(1, DB::table('backup_verification_logs')->where('backup_label', 'QA-Backup-01')->count());
        $this->actingAsWithMfa($owner)->get(route('admin.governance.runbook'))->assertOk()->assertSee('Presence Transparency');
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Privacy Policy')->assertSee('#080A07');
        $this->get(route('legal.terms'))->assertOk()->assertSee('Terms of Service')->assertSee('#080A07');
    }

    public function test_workspace_pages_render_in_dark_mode_and_enforce_access(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'password' => 'OwnerPass!123',
        ]);
        $viewer = User::factory()->create(['role' => 'viewer', 'status' => 'active']);
        $approver = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        // Verify step-up reauth gate triggers before unlock, then unlocks cleanly (12.1)
        $this->actingAsWithMfa($owner)->get(route('admin.god-settings.index'))->assertRedirect(route('admin.god-settings.reauth'));
        $this->actingAsWithMfa($owner)->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'OwnerPass!123'])->assertOk();

        $ownerRoutes = [
            route('admin.dashboard'),
            route('admin.work.index'),
            route('admin.invoices.index'),
            route('admin.finance.index'),
            route('admin.traffic.index'),
            route('admin.users.index'),
            route('admin.staff.index'),
            route('admin.onboarding.index'),
            route('admin.notifications.index'),
            route('admin.settings.index'),
            route('admin.god-settings.index'),
            route('admin.governance.runbook'),
            route('legal.privacy'),
            route('legal.terms'),
        ];

        foreach ($ownerRoutes as $url) {
            $res = $this->actingAsWithMfa($owner)->get($url);
            $this->assertSame(200, $res->getStatusCode(), "Expected 200 for {$url}, got {$res->getStatusCode()} -> ".($res->headers->get('Location') ?? ''));
            $res->assertSee('#080A07');
        }

        // Exercise interactive UI endpoints cleanly
        $this->actingAsWithMfa($approver)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Cloud Host',
            'category_kind' => 'expense',
            'incurred_date' => '2026-12-01',
            'currency' => 'USD',
            'amount' => '150.00',
            'description' => 'Monthly server fee',
        ])->assertRedirect();

        // Verify restricted governance/finance routes deny Viewer cleanly (403)
        foreach ([
            route('admin.finance.index'),
            route('admin.users.index'),
            route('admin.staff.index'),
            route('admin.settings.index'),
            route('admin.god-settings.index'),
            route('admin.governance.runbook'),
        ] as $restrictedUrl) {
            $this->actingAsWithMfa($viewer)->get($restrictedUrl)->assertForbidden();
        }

        // Verify custom cursor CSS/JS fixes & no missing iconnn.png 404
        $styleCss = file_get_contents(public_path('css/style.css')) ?: '';
        $scrollJs = file_get_contents(public_path('js/scroll.js')) ?: '';
        $workspaceCss = file_get_contents(public_path('css/workspace.css')) ?: '';

        $this->assertStringNotContainsString('iconnn.png', $styleCss);
        $this->assertStringContainsString('any-pointer: fine', $styleCss);
        $this->assertStringContainsString('cursor: text !important', $styleCss);
        $this->assertStringContainsString('cursor: not-allowed !important', $styleCss);
        $this->assertStringContainsString("e.pointerType !== 'mouse'", $scrollJs);
        $this->assertStringContainsString('disableCursor', $scrollJs);
        $this->assertStringContainsString('cursor: pointer', $workspaceCss);
        $this->assertStringContainsString('cursor: not-allowed', $workspaceCss);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="custom-cursor-dot" aria-hidden="true"', false)
            ->assertDontSee('id="bg"', false)
            ->assertDontSee('js/bg.js', false);
        $this->assertFileDoesNotExist(public_path('js/bg.js'));
    }
}
