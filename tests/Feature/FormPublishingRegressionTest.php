<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FormBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FormPublishingRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkbox_and_schedule_are_honored_by_both_public_endpoints(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $this->post(route('admin.forms.store'), ['title' => 'No sheet'])->assertRedirect();
        $this->assertDatabaseHas('forms', ['title' => 'No sheet', 'linked_sheet_id' => null]);
        $this->assertDatabaseCount('sheet_workbooks', 0);
        $this->post(route('admin.forms.store'), ['title' => 'With sheet', 'create_linked_sheet' => '1'])->assertRedirect();
        $this->assertDatabaseCount('sheet_workbooks', 1);

        $form = DB::table('forms')->where('title', 'With sheet')->firstOrFail();
        $publish = route('admin.forms.publish', $form->id);
        $this->get(route('admin.forms.edit', $form->id))->assertOk()->assertSee('datetime-local');
        $settings = [
            'status' => 'scheduled', 'timezone' => 'Asia/Dhaka',
            'questions' => [['type' => 'short_text', 'question_id' => 'name', 'label' => 'Name']],
        ];
        $this->post($publish, $settings)->assertSessionHasErrors('opens_at');
        $settings['opens_at'] = '2026-06-22T11:00';
        $settings['closes_at'] = '2026-06-22T10:00';
        $this->post($publish, $settings)->assertSessionHasErrors('closes_at');
        $settings['closes_at'] = '2026-06-22T12:00';
        $this->post($publish, $settings)->assertRedirect()->assertSessionHasNoErrors();

        $url = route('forms.public.show', $form->slug);
        $submit = route('forms.public.submit', $form->slug);
        $this->travelTo(\Carbon\Carbon::parse('2026-06-22 04:59:59 UTC'));
        $this->get($url)->assertOk()->assertDontSee('Submit Response');
        $this->post($submit)->assertStatus(409);
        $this->travel(1)->second();
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Submit Response');
        $this->post($submit, ['answers' => ['name' => 'Sample']])->assertRedirect();
        $this->travel(1)->hour();
        $this->get($url)->assertOk()->assertDontSee('Submit Response');
        $this->post($submit)->assertStatus(409);
        DB::table('forms')->where('id', $form->id)->update(['opens_at' => null, 'closes_at' => null]);
        $this->get($url)->assertOk()->assertDontSee('Submit Response');
        $this->post($submit)->assertStatus(409);
        $this->assertDatabaseCount('form_responses', 1);
    }

    public function test_selecting_an_existing_workbook_does_not_create_a_second_workbook(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $workbook = app(\App\Services\SheetService::class)->createWorkbook($owner, 'Existing workbook');
        $this->actingAsWithMfa($owner)->post(route('admin.forms.store'), [
            'title' => 'Existing workbook form', 'linked_sheet_id' => $workbook->id, 'create_linked_sheet' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('sheet_workbooks', 1);
        $this->assertDatabaseHas('forms', ['linked_sheet_id' => $workbook->id]);
        $this->post(route('admin.forms.store'), [
            'title' => 'Second form', 'linked_sheet_id' => $workbook->id,
        ])->assertSessionHasErrors('linked_sheet_id');
        $this->assertDatabaseCount('forms', 1);
    }

    public function test_choices_are_validated_and_columns_are_stable_when_questions_move(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $forms = app(FormBuilderService::class);
        $form = $forms->createForm($admin, 'Feedback', ['create_linked_sheet' => true]);
        $select = [
            'question_id' => 'color', 'label' => 'Color', 'type' => 'dropdown', 'required' => true,
            'options' => [['label' => 'Red'], ['label' => 'Blue']],
        ];
        $note = ['question_id' => 'note', 'label' => 'Note', 'type' => 'long_text'];
        $forms->publishVersion($admin, $form->id, [$select, $note]);
        $url = route('forms.public.show', $form->slug);
        $submit = route('forms.public.submit', $form->slug);
        $this->get($url)->assertOk()->assertSee('<select id="q-color"', false)->assertSee('Blue');
        $this->from($url)->post($submit, ['answers' => ['color' => 'Green', 'note' => 'Retained']])->assertSessionHasErrors('color');
        $this->get($url)->assertSee('Retained');
        $this->post($submit, ['answers' => ['color' => 'Red']])->assertSessionHasNoErrors();
        $forms->publishVersion($admin, $form->id, [$note, $select]);
        $this->post($submit, ['answers' => ['color' => 'Blue', 'note' => 'Latest']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('form_responses', 2);
        $this->assertDatabaseHas('sheet_cells', ['source_question_id' => 'color', 'col_index' => 3, 'raw_value' => 'Blue']);
        $this->assertDatabaseHas('sheet_cells', ['source_question_id' => 'note', 'col_index' => 4, 'raw_value' => 'Latest']);
        $forms->publishVersion($admin, $form->id, [$note]);
        $csv = $forms->exportResponsesCsv($admin, $form->id);
        $this->assertStringContainsString('Color,Note', $csv);
        $this->assertStringContainsString('Blue,Latest', $csv);
    }
}
