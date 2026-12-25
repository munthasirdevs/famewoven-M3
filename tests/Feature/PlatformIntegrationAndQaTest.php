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
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $doc = app(DocumentService::class)->createDocument($owner, 'Travel plan', '<p>Itinerary</p>');
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAsWithMfa($owner)->post(route('admin.files.upload'), [
            'entity_type' => 'document',
            'entity_id' => $doc->id,
            'file' => UploadedFile::fake()->createWithContent('itinerary.txt', 'Flight itinerary'),
        ])->assertStatus(503);

        $this->assertDatabaseCount('workspace_files', 0);
    }

    public function test_file_listing_follows_form_response_permission(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $collaborator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $forms = app(FormBuilderService::class);
        $form = $forms->createForm($owner, 'Event intake');
        $forms->publishVersion($owner, $form->id, [
            ['question_id' => 'q_name', 'type' => 'short_text', 'label' => 'Name', 'required' => true],
        ], 'open');
        $form = DB::table('forms')->where('id', $form->id)->first();
        $response = $forms->submitResponse($form, ['q_name' => 'Amina'], 'event-intake-001')['response'];
        $file = app(WorkspaceFileService::class)->uploadPrivateFile($owner, 'form_response', $response->id, 'itinerary.txt', 'text/plain', 'Flight itinerary');

        $this->actingAsWithMfa($owner)->get(route('admin.files.download', $file->id))->assertOk();
        $forms->setCollaborator($owner, $form->id, $collaborator->id, 'responder_viewer', true, false);
        $this->actingAsWithMfa($collaborator)->get(route('admin.governance.runbook'))->assertOk()->assertSee('itinerary.txt');
        $this->get(route('admin.files.download', $file->id))->assertOk();

        $forms->revokeCollaborator($owner, $form->id, $collaborator->id);
        $this->get(route('admin.governance.runbook'))->assertOk()->assertDontSee('itinerary.txt');
        $this->get(route('admin.files.download', $file->id))->assertForbidden();
    }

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
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Privacy Policy')->assertSee('#080A07');
        $this->get(route('legal.terms'))->assertOk()->assertSee('Terms of Service')->assertSee('#080A07');
    }

    public function test_all_twelve_modules_ui_pages_render_in_dark_mode_with_rbac_and_forms_working(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
            'is_designated_owner' => true,
            'password' => 'OwnerPass!123',
        ]);
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $approver = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);

        // Seed 1 Sheet, 1 Form, 1 Doc so detail views render too
        $wb = app(SheetService::class)->createWorkbook($owner, 'Audit Sheet');
        $form = app(FormBuilderService::class)->createForm($owner, 'Audit Form');
        $doc = app(DocumentService::class)->createDocument($owner, 'Audit Doc', '<p>Audit text</p>');

        // Verify step-up reauth gate triggers before unlock, then unlocks cleanly (12.1)
        $this->actingAsWithMfa($owner)->get(route('admin.god-settings.index'))->assertRedirect(route('admin.god-settings.reauth'));
        $this->actingAsWithMfa($owner)->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'OwnerPass!123'])->assertOk();

        $ownerRoutes = [
            route('admin.dashboard'),
            route('admin.work.index'),
            route('admin.sheets.index'),
            route('admin.sheets.show', $wb->id),
            route('admin.forms.index'),
            route('admin.forms.edit', $form->id),
            route('admin.forms.responses', $form->id),
            route('admin.documents.index'),
            route('admin.documents.show', $doc->id),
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
            route('forms.public.show', $form->slug),
            route('legal.privacy'),
            route('legal.terms'),
        ];

        foreach ($ownerRoutes as $url) {
            $res = $this->actingAsWithMfa($owner)->get($url);
            $this->assertSame(200, $res->getStatusCode(), "Expected 200 for {$url}, got {$res->getStatusCode()} -> ".($res->headers->get('Location') ?? ''));
            $res->assertSee('#080A07');
        }

        // Exercise interactive UI endpoints cleanly
        $this->actingAsWithMfa($owner)->post(route('admin.sheets.tabs.store', $wb->id), ['title' => 'Metrics'])->assertRedirect();
        $this->actingAsWithMfa($owner)->post(route('admin.documents.folders.store'), ['name' => 'Legal Briefs'])->assertRedirect();
        $this->actingAsWithMfa($owner)->post(route('admin.documents.review-status', $doc->id), ['review_status' => 'in_review'])->assertRedirect();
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
