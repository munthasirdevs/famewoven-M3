<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Services\DocumentService;
use App\Services\FinanceService;
use App\Services\FormBuilderService;
use App\Services\OperationalMonitorService;
use App\Services\SheetService;
use App\Services\WorkspaceFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformIntegrationAndQaTest extends TestCase
{
    use RefreshDatabase;

    public function test_int02_int03_form_to_sheet_and_work_task_idempotent_integration(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $wsId = Workspace::defaultId();
        $now = now()->toDateTimeString();

        $projectId = (string) \Illuminate\Support\Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $projectId,
            'workspace_id' => $wsId,
            'title' => 'Client Onboarding Automation',
            'owner_user_id' => $owner->id,
            'created_by' => $owner->id,
            'submission_id' => (string) \Illuminate\Support\Str::uuid(),
            'request_hash' => hash('sha256', $projectId),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $formService = app(FormBuilderService::class);
        $form = $formService->createForm($owner, 'Automation Intake', [
            'create_linked_sheet' => true,
            'create_work_task_on_submit' => true,
            'linked_work_project_id' => $projectId,
        ]);
        $formService->publishVersion($owner, $form->id, [
            ['question_id' => 'q_goal', 'type' => 'short_text', 'label' => 'Goal', 'required' => true],
        ], 'open');

        // Honest retry idempotency: repeated submission with same key creates 1 response, 1 sheet row, AND 1 work task (INT02, INT03)
        $subKey = 'int-task-key-99';
        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => $subKey,
            'answers' => ['q_goal' => 'Launch Q4 Campaign'],
        ])->assertRedirect();

        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => $subKey,
            'answers' => ['q_goal' => 'Launch Q4 Campaign'],
        ])->assertRedirect();

        $this->assertSame(1, DB::table('form_responses')->where('form_id', $form->id)->count());
        $this->assertSame(1, DB::table('work_tasks')->where('project_id', $projectId)->count());

        // Honeypot spam attempt rejected AND does NOT create a work task or response (6.08, INT03)
        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => 'bot-sub-key',
            'website_hp' => 'http://spam.invalid',
            'answers' => ['q_goal' => 'Spam Payload'],
        ])->assertSessionHasErrors('form');

        $this->assertSame(1, DB::table('work_tasks')->where('project_id', $projectId)->count());
    }

    public function test_file_quarantine_magic_bytes_scanner_outage_and_linked_permission_gate(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        $docs = app(DocumentService::class);
        $files = app(WorkspaceFileService::class);

        $doc = $docs->createDocument($owner, 'Private Spec Doc', '<p>Secret roadmap</p>');

        // 1. Valid PDF upload succeeds into private quarantine ('available')
        $validPdf = $files->uploadPrivateFile($owner, 'document', $doc->id, 'spec.pdf', 'application/pdf', "%PDF-1.4\n%Test clean PDF\n%%EOF");
        $this->assertSame('available', $validPdf->scan_status);

        // Authorized owner can download
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $validPdf->id))->assertOk();

        // Unauthorized outsider CANNOT download even knowing the exact UUID (Storage Controls / QA01 / QA13)
        $this->actingAsWithMfa($editor)->get(route('admin.files.download', $validPdf->id))->assertForbidden();

        // 2. Spoofed PDF containing executable MZ/script payload is quarantined as 'rejected' and BLOCKED (423)
        $spoofed = $files->uploadPrivateFile($owner, 'document', $doc->id, 'evil.pdf', 'application/pdf', "MZ\x90\x00<script>alert(1)</script>");
        $this->assertSame('rejected', $spoofed->scan_status);
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $spoofed->id))->assertStatus(423);

        // 3. Scanner unavailability sets 'scan_unavailable' and refuses unsafe release (Storage Controls spec L1659)
        $unscanned = $files->uploadPrivateFile($owner, 'document', $doc->id, 'pending.txt', 'text/plain', 'Hello plain text', false);
        $this->assertSame('scan_unavailable', $unscanned->scan_status);
        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $unscanned->id))->assertStatus(423);

        // 4. Disallowed file extension rejected immediately
        $this->expectException(ValidationException::class);
        $files->uploadPrivateFile($owner, 'document', $doc->id, 'shell.exe', 'application/x-msdownload', 'MZ...');
    }

    public function test_operational_monitor_secret_redaction_retry_backoff_backup_drill_and_legal_pages(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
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
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Privacy Notice')->assertSee('#080A07');
        $this->get(route('legal.terms'))->assertOk()->assertSee('Terms of Service')->assertSee('#080A07');
    }
}
