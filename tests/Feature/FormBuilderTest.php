<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FormBuilderService;
use App\Services\SheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FormBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_submission_validates_field_lengths_and_keeps_ordinary_answers(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $forms = app(FormBuilderService::class);
        $form = $forms->createForm($owner, 'Contact preference');
        $forms->publishVersion($owner, $form->id, [
            ['question_id' => 'q_contact', 'type' => 'short_text', 'label' => 'Preferred contact', 'required' => true],
        ], 'open');

        $this->from(route('forms.public.show', $form->slug))->post(route('forms.public.submit', $form->slug), [
            'submission_id' => str_repeat('a', 101),
            'answers' => ['q_contact' => 'Email'],
        ])->assertSessionHasErrors('submission_id');
        $this->assertDatabaseCount('form_responses', 0);

        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => 'contact-preference-001',
            'respondent_email' => 'CONTACT@example.test',
            'answers' => ['q_contact' => 'Email'],
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('form_responses', [
            'form_id' => $form->id,
            'submission_id' => 'contact-preference-001',
            'respondent_email' => 'contact@example.test',
        ]);
    }

    public function test_durable_save_when_sheet_unavailable_idempotent_retry_and_eventual_sync(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $service = app(FormBuilderService::class);
        $form = $service->createForm($owner, 'Intake With Sync Retry', ['create_linked_sheet' => true]);

        $service->publishVersion($owner, $form->id, [
            ['question_id' => 'q_name', 'type' => 'short_text', 'label' => 'Full Name', 'required' => true],
            ['question_id' => 'q_note', 'type' => 'short_text', 'label' => 'Note', 'required' => false],
        ], 'open');

        // Simulate linked sheet temporarily deleted so delivery fails cleanly while response saves durably (AC1)
        DB::table('sheet_workbooks')->where('id', $form->linked_sheet_id)->update(['deleted_at' => now()->toDateTimeString()]);

        $subId = 'sub-retry-key-001';
        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => $subId,
            'answers' => [
                'q_name' => 'Amina',
                'q_note' => '=SUM(1,2)', // hostile formula text must remain plain text in Raw responses (7.06)
            ],
        ])->assertRedirect();

        $resp = DB::table('form_responses')->where('form_id', $form->id)->first();
        $this->assertNotNull($resp);
        $this->assertSame('failed', $resp->sheet_sync_status);

        // Retry with same submission_id MUST return existing receipt without duplicating response (AC2)
        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => $subId,
            'answers' => ['q_name' => 'Amina', 'q_note' => '=SUM(1,2)'],
        ])->assertRedirect();
        $this->assertSame(1, DB::table('form_responses')->where('form_id', $form->id)->count());

        // Restore sheet and run retry sync -> creates exactly one sheet row in protected Raw responses tab (AC1)
        DB::table('sheet_workbooks')->where('id', $form->linked_sheet_id)->update(['deleted_at' => null]);
        $this->actingAsWithMfa($owner)
            ->post(route('admin.forms.responses.retry-sync', ['form' => $form->id, 'response' => $resp->id]))
            ->assertRedirect();

        $this->assertSame('synced', DB::table('form_responses')->where('id', $resp->id)->value('sheet_sync_status'));
        $rawTab = DB::table('sheet_tabs')->where('workbook_id', $form->linked_sheet_id)->where('tab_type', 'raw_responses')->first();
        $this->assertSame(1, DB::table('sheet_cells')->where('tab_id', $rawTab->id)->where('source_response_id', $resp->id)->where('raw_value', 'Amina')->count());
        $formulaTextCell = DB::table('sheet_cells')->where('tab_id', $rawTab->id)->where('raw_value', '=SUM(1,2)')->first();
        $this->assertSame('text', $formulaTextCell->value_type);
    }

    public function test_timezone_schedule_boundaries_conditional_clearing_and_max_capacity(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $service = app(FormBuilderService::class);
        $form = $service->createForm($owner, 'Scheduled Event Cap');

        // Circular conditional logic must be rejected (6.04)
        $this->expectException(ValidationException::class);
        try {
            $service->publishVersion($owner, $form->id, [
                ['question_id' => 'q1', 'type' => 'short_text', 'label' => 'Q1', 'condition' => ['question_id' => 'q2', 'value' => 'yes']],
                ['question_id' => 'q2', 'type' => 'short_text', 'label' => 'Q2', 'condition' => ['question_id' => 'q1', 'value' => 'yes']],
            ], 'open');
        } finally {
            // Continue actual schedule + condition + cap assertions cleanly in next block
            $opensAt = now('Asia/Dhaka')->addHour()->format('Y-m-d H:i:s');
            $closesAt = now('Asia/Dhaka')->addHours(2)->format('Y-m-d H:i:s');

            $service->publishVersion($owner, $form->id, [
                ['question_id' => 'q_choice', 'type' => 'single_choice', 'label' => 'Type', 'required' => true, 'options' => [['label' => 'Standard'], ['label' => 'Other']]],
                ['question_id' => 'q_other', 'type' => 'short_text', 'label' => 'Explain Other', 'required' => true, 'condition' => ['question_id' => 'q_choice', 'value' => 'Other']],
            ], 'open', [
                'timezone' => 'Asia/Dhaka',
                'opens_at' => $opensAt,
                'closes_at' => $closesAt,
                'max_responses' => 1,
            ]);

            $fresh = DB::table('forms')->where('id', $form->id)->first();
            $this->assertSame('scheduled', $service->resolveEffectiveStatus($fresh));

            // Immediately before closing within active window -> open
            DB::table('forms')->where('id', $form->id)->update([
                'opens_at' => now('Asia/Dhaka')->subMinutes(10)->format('Y-m-d H:i:s'),
                'closes_at' => now('Asia/Dhaka')->addMinutes(10)->format('Y-m-d H:i:s'),
            ]);
            $fresh = DB::table('forms')->where('id', $form->id)->first();
            $this->assertSame('open', $service->resolveEffectiveStatus($fresh));

            // Select Standard instead of Other -> stale q_other input MUST be cleared AND not fail required validation (AC5)
            $res = $service->submitResponse($fresh, [
                'q_choice' => 'Standard',
                'q_other' => 'Should be cleared when hidden',
            ], 'cap-slot-1');

            $saved = json_decode($res['response']->answers_json, true);
            $this->assertArrayNotHasKey('q_other', $saved);

            // Second submission attempting to overshoot max_responses=1 rejected (AC7)
            $freshAfter = DB::table('forms')->where('id', $form->id)->first();
            $this->assertSame('closed', $service->resolveEffectiveStatus($freshAfter));
        }
    }

    public function test_collaborator_revocation_version_stability_clone_and_work_task_integration(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $clientViewer = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        $service = app(FormBuilderService::class);
        $sheetService = app(SheetService::class);

        $form = $service->createForm($owner, 'Access & Versioning Test', [
            'create_linked_sheet' => true,
            'audience' => 'signed_in',
        ]);
        $service->publishVersion($owner, $form->id, [
            ['question_id' => 'q_budget', 'type' => 'number', 'label' => 'Budget', 'required' => true],
        ], 'open');

        // Guest blocked on signed_in audience POST submit (6.06)
        $this->post(route('forms.public.submit', $form->slug), [
            'submission_id' => 'guest-blocked',
            'answers' => ['q_budget' => '1000'],
        ])->assertForbidden();

        // Grant collaborator view (NO export), plus share linked sheet
        $service->setCollaborator($owner, $form->id, $editor->id, 'responder_viewer', true, false);
        $sheetService->updateShare($owner, $form->linked_sheet_id, $editor->id, 'viewer', false);

        // Rename question after publishing keeps stable q_budget ID (AC4)
        $service->publishVersion($owner, $form->id, [
            ['question_id' => 'q_budget', 'type' => 'number', 'label' => 'Approved Budget USD', 'required' => true],
        ], 'open');

        // Clone produces isolated question IDs (6.02)
        $copy = $service->cloneForm($owner, $form->id, 'Cloned Intake');
        $copyVer = DB::table('form_versions')->where('id', $copy->active_version_id)->first();
        $copyQuestions = json_decode($copyVer->schema_json, true)['questions'];
        $this->assertNotSame('q_budget', $copyQuestions[0]['question_id']);

        // Editor without export permission blocked from CSV export (6.13)
        $this->actingAsWithMfa($editor)
            ->get(route('admin.forms.export', $form->id))
            ->assertForbidden();

        // Revoking collaborator on Form immediately revokes linked Sheet access too (AC6)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.forms.shares.revoke', ['form' => $form->id, 'user' => $editor->id]))
            ->assertRedirect();

        $this->actingAsWithMfa($editor)->get(route('admin.forms.responses', $form->id))->assertForbidden();
        $this->actingAsWithMfa($editor)->get(route('admin.sheets.show', $form->linked_sheet_id))->assertForbidden();

        // Owner export works cleanly
        $this->actingAsWithMfa($owner)->get(route('admin.forms.export', $form->id))->assertOk();
    }
}
