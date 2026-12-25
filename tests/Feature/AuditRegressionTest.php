<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Models\WorkspaceSetting;
use App\Services\DocumentService;
use App\Services\FormBuilderService;
use App\Services\GeneralSettingsService;
use App\Services\GodSettingsService;
use App\Services\InvoiceLifecycleService;
use App\Services\SheetService;
use App\Services\TrafficIngestionService;
use App\Support\AnalyticsConsent;
use App\Support\InvoiceDrafts;
use App\Support\PublicTrafficEvents;
use App\Support\SheetFormulaEngine;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_sanitizer_blocks_obfuscated_xss_and_preserves_safe_markup(): void
    {
        $service = app(DocumentService::class);

        $dirty = '<p>Hello <strong>Team</strong></p>'
            .'<script>alert(1)</script>'
            .'<svg onload=alert(1)></svg>'
            .'<img src=x onerror=alert(1)>'
            .'<a href=javascript:alert(1)>unquoted</a>'
            .'<a href="&#x6a;avascript:alert(1)">entity</a>'
            .'<a href="https://famewoven.com/docs" onclick="alert(1)">valid</a>';

        $clean = $service->sanitizeRichHtml($dirty);

        $this->assertStringContainsString('<p>Hello <strong>Team</strong></p>', $clean);
        $this->assertStringContainsString('href="https://famewoven.com/docs"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringNotContainsString('<script', strtolower($clean));
        $this->assertStringNotContainsString('<svg', strtolower($clean));
        $this->assertStringNotContainsString('onerror', strtolower($clean));
        $this->assertStringNotContainsString('onload', strtolower($clean));
        $this->assertStringNotContainsString('onclick', strtolower($clean));
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
    }

    public function test_cross_parent_idors_are_rejected_across_sheets_documents_forms_and_invoices(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($owner);

        // 1. Cross-workbook tab IDOR on SheetService (exportSafeCsv, buildGridWithFilter, route export)
        $sheetService = app(SheetService::class);
        $wbA = $sheetService->createWorkbook($owner, 'Workbook A');
        $wbB = $sheetService->createWorkbook($owner, 'Workbook B');
        $tabB = DB::table('sheet_tabs')->where('workbook_id', $wbB->id)->firstOrFail();

        $this->get(route('admin.sheets.export', ['workbook' => $wbA->id, 'tab' => $tabB->id]))
            ->assertNotFound();

        $threwGrid = false;
        try {
            $sheetService->buildGridWithFilter($owner, $wbA->id, (int) $tabB->id);
        } catch (RecordNotFoundException) {
            $threwGrid = true;
        }
        $this->assertTrue($threwGrid);

        // 2. Cross-document comment parent IDOR
        $docService = app(DocumentService::class);
        $docA = $docService->createDocument($owner, 'Doc A', '<p>Alpha</p>');
        $docB = $docService->createDocument($owner, 'Doc B', '<p>Beta</p>');
        $commentB = $docService->addComment($owner, $docB->id, 'Comment on B');

        $threwDoc = false;
        try {
            $docService->addComment($owner, $docA->id, 'Spoofed reply', null, $commentB);
        } catch (NotFoundHttpException) {
            $threwDoc = true;
        }
        $this->assertTrue($threwDoc);

        // 3. Cross-form retry-sync IDOR
        $formService = app(FormBuilderService::class);
        $questions = [['type' => 'short_text', 'label' => 'Company', 'required' => true]];
        $formA = $formService->createForm($owner, 'Form A');
        $formService->publishVersion($owner, $formA->id, $questions, 'open');
        $formB = $formService->createForm($owner, 'Form B');
        $formService->publishVersion($owner, $formB->id, $questions, 'open');
        $qB = json_decode(DB::table('form_versions')->where('form_id', $formB->id)->value('schema_json'), true)['questions'][0]['question_id'];
        $respB = $formService->submitResponse(DB::table('forms')->where('id', $formB->id)->firstOrFail(), [$qB => 'Acme'], (string) Str::uuid(), $owner)['response'];

        $this->post(route('admin.forms.responses.retry-sync', ['form' => $formA->id, 'response' => $respB->id]))
            ->assertNotFound();

        // 4. Cross-invoice payment confirmation, reversal, and refund linkage IDOR
        $wsId = Workspace::defaultId();
        Storage::fake('local');
        $invService = app(InvoiceLifecycleService::class);
        $invAId = $this->issueTestInvoice($owner, $wsId, 'Acme A');
        $invBId = $this->issueTestInvoice($owner, $wsId, 'Acme B');

        $paymentBId = (int) $this->postJson(route('admin.invoices.payments.store', $invBId), [
            'amount' => '100.00',
            'currency' => 'USD',
            'payment_method' => 'bank_transfer',
            'confirmed' => false,
        ])->assertStatus(201)->json('payment.id');

        $this->postJson(route('admin.invoices.payments.confirm', ['invoice' => $invAId, 'payment' => $paymentBId]))
            ->assertNotFound();
        $this->postJson(route('admin.invoices.payments.reverse', ['invoice' => $invAId, 'payment' => $paymentBId]), ['reason' => 'Wrong invoice'])
            ->assertNotFound();

        $this->postJson(route('admin.invoices.payments.confirm', ['invoice' => $invBId, 'payment' => $paymentBId]))
            ->assertOk();
        $this->postJson(route('admin.invoices.payments.store', $invAId), [
            'amount' => '100.00',
            'currency' => 'USD',
            'payment_method' => 'bank_transfer',
            'confirmed' => true,
        ])->assertStatus(201);

        $threwRefund = false;
        try {
            $invService->recordRefund($owner, $invAId, [
                'amount' => '25.00',
                'payment_id' => $paymentBId,
                'reason' => 'Cross-invoice payment probe',
            ]);
        } catch (NotFoundHttpException) {
            $threwRefund = true;
        }
        $this->assertTrue($threwRefund);
    }

    public function test_traffic_ingestion_ignores_untrusted_internal_header_and_safely_handles_non_string_visitor_id(): void
    {
        $this->withCredentials();
        $pref = $this->postJson(route('privacy.analytics-preference'), ['choice' => 'analytics'])->assertOk();
        $cookieVal = $pref->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue();

        $eventId = (string) Str::uuid();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $cookieVal)
            ->withHeaders(['X-Famewoven-Internal' => '1'])
            ->postJson(route('traffic.collect'), [
                'event_id' => $eventId,
                'site_id' => PublicTrafficEvents::SITE_ID,
                'event_type' => 'page_view',
                'path' => '/about',
                'occurred_at' => now('UTC')->toIso8601String(),
            ])
            ->assertCreated();

        $record = VisitorTraffic::query()->where('event_id', $eventId)->firstOrFail();
        $this->assertNotSame(VisitorTraffic::CLASS_INTERNAL, $record->traffic_classification);

        $request = Request::create('/telemetry/events', 'POST');
        $result = app(TrafficIngestionService::class)->ingest($request, [
            'visitor_id' => ['nested' => 'array'],
        ]);
        $this->assertSame('declined', $result['status']);
    }

    public function test_sheet_formula_engine_evaluates_nested_functions_and_preserves_error_codes(): void
    {
        $cells = [
            '1:1' => ['raw_value' => '100', 'value_type' => 'number'],
            '2:1' => ['raw_value' => '250', 'value_type' => 'number'],
            '3:1' => ['raw_value' => '=1 + IF(A1>50, SUM(A1:A2), 0)', 'value_type' => 'formula'],
            '4:1' => ['raw_value' => '=1 + AVERAGE(Z99)', 'value_type' => 'formula'],
        ];

        $evaluated = SheetFormulaEngine::evaluateTab($cells);

        $this->assertSame('351', $evaluated['3:1']['computed_value']);
        $this->assertNull($evaluated['3:1']['error_code']);
        $this->assertSame('#DIV/0!', $evaluated['4:1']['error_code']);
    }

    public function test_god_settings_super_admin_candidates_uses_memberships_and_privacy_proposal_increments_version(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
            'is_designated_owner' => true,
            'password' => Hash::make('OwnerSecretPass!123'),
        ]);
        $promoted = User::factory()->create([
            'name' => 'Promoted Super Candidate',
            'role' => User::ROLE_VIEWER,
            'status' => 'active',
            'is_designated_owner' => false,
        ]);
        $promoted->grantWorkspaceRole(User::ROLE_SUPER_ADMIN);

        $this->actingAsWithMfa($owner);
        $this->post(route('admin.god-settings.reauth.verify'), ['password' => 'OwnerSecretPass!123'])->assertRedirect();

        $this->get(route('admin.god-settings.index'))
            ->assertOk()
            ->assertSee('Promoted Super Candidate');

        // Seed existing retention setting at version 4 and verify shortening increments version to 5.
        $wsId = Workspace::defaultId();
        WorkspaceSetting::query()->updateOrCreate(
            ['workspace_id' => $wsId, 'setting_key' => 'privacy_retention_traffic_events_days'],
            ['value' => '180', 'version' => 4, 'updated_by' => $owner->getKey()]
        );

        $general = app(GeneralSettingsService::class);
        $ret = $general->proposeRetentionChange($owner, 'traffic_events', 60, 'Shorten telemetry retention to 60 days.', $wsId);
        $proposal = DB::table('workspace_privacy_proposals')->where('proposal_id', $ret['proposal']->proposal_id)->firstOrFail();

        app(GodSettingsService::class)->submitProposal(
            $owner,
            'retention_compliance',
            'approve_privacy_proposal',
            ['workspace_privacy_proposal_id' => $proposal->proposal_id],
            'Approve retention shortening in sole-owner mode.',
            null,
            true
        );

        $setting = WorkspaceSetting::query()
            ->where('workspace_id', $wsId)
            ->where('setting_key', 'privacy_retention_traffic_events_days')
            ->firstOrFail();
        $this->assertSame('60', (string) $setting->value);
        $this->assertSame(5, (int) $setting->version);
    }

    public function test_scheduler_registers_access_commands_and_log_viewer_handles_large_tail_reads(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' | ');
        $this->assertStringContainsString('access:check-expired', $events);
        $this->assertStringContainsString('access:review-schedule', $events);

        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->artisan('access:review-schedule')->assertExitCode(0);

        $logPath = $this->useTemporaryLog();
        File::ensureDirectoryExists(dirname($logPath));
        $hadOriginal = File::exists($logPath);
        $original = $hadOriginal ? File::get($logPath) : null;

        try {
            // Write >600 KB log file with a distinctive recent entry near the tail
            $padding = str_repeat("[2026-01-01 00:00:00] local.INFO: Padded audit entry\n", 12000);
            $tail = "[2026-12-02 05:00:00] local.ERROR: TailProbeToken9981 detected in bounded read\n";
            File::put($logPath, $padding.$tail);

            $this->actingAsWithMfa($superAdmin)
                ->get(route('admin.logs.system', ['search' => 'TailProbeToken9981']))
                ->assertOk()
                ->assertSee('TailProbeToken9981');
        } finally {
            if ($hadOriginal) {
                File::put($logPath, (string) $original);
            } else {
                File::delete($logPath);
            }
        }
    }

    private function issueTestInvoice(User $actor, int $wsId, string $clientName): int
    {
        DB::table('invoice_calculation_policies')->updateOrInsert(
            ['workspace_id' => $wsId, 'policy_key' => 'usd-std-audit'],
            [
                'label' => 'USD Audit Policy',
                'approval_reference' => 'GOV-AUDIT-USD',
                'currency' => 'USD',
                'currency_scale' => 2,
                'method' => 'round_lines_discount_then_invoice_tax',
                'money_rounding' => 'HalfUp',
                'tax_rounding' => 'HalfUp',
                'tax_mode' => 'none',
                'tax_rate' => null,
                'revenue_recognition' => 'earned',
                'status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $draftId = InvoiceDrafts::create($wsId, $actor->getKey(), (string) Str::uuid());
        InvoiceDrafts::save(
            $wsId,
            $actor->getKey(),
            $draftId,
            (string) Str::uuid(),
            1,
            [
                'customer_name' => $clientName,
                'customer_billing_address' => '100 Main St, Austin TX',
                'customer_billing_email' => Str::slug($clientName).'@example.test',
                'project_reference' => 'PRJ-AUDIT',
                'currency' => 'USD',
                'layout' => 'standard',
                'issue_date' => '2026-12-01',
                'due_date' => '2026-12-15',
                'terms' => 'Net 14',
                'notes' => 'Audit test',
                'calculation_policy' => 'usd-std-audit',
                'items' => [[
                    'id' => (string) Str::uuid(),
                    'description' => 'Retainer',
                    'quantity' => '1',
                    'unit' => 'unit',
                    'unit_price' => '500.00',
                ]],
            ],
            hash('sha256', Str::uuid()->toString())
        );

        return (int) $this->postJson(route('admin.invoice-drafts.issue', $draftId), [
            'issue_id' => (string) Str::uuid(),
        ])->assertStatus(201)->json('invoice.id');
    }
}
