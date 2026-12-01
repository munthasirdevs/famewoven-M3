<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkTaskBreakdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_subtasks_are_independently_assignable_and_do_not_double_count_project_deliverables(): void
    {
        $this->enableForgeryChecks();
        $owner = $this->staff(User::ROLE_EDITOR);
        $childAssignee = $this->staff(User::ROLE_VIEWER);
        $parentAssignee = $this->staff(User::ROLE_VIEWER);
        $this->actingAsWithMfa($owner);
        $project = $this->project('Production breakdown');
        $parent = $this->task($project, 'Parent deliverable', ['assignee_id' => $parentAssignee->id, 'status' => 'in_progress']);
        $otherParent = $this->task($project, 'Separate deliverable');
        $cancelled = $this->task($project, 'Cancelled deliverable');
        $this->transition($cancelled, 'cancel', ['reason' => 'Cancelled example work'])->assertStatus(303);
        $parentDetail = $this->detail($parent)->assertOk();
        $parentDetail->assertViewHas('subtaskProgress', ['done' => 0, 'total' => 0])->assertViewHas('checklistProgress', ['done' => 0, 'total' => 0]);
        $this->assertDatabaseHas('work_tasks', ['id' => $parent, 'revision' => 1]);

        $create = route('admin.work.tasks.subtasks.create', $parent);
        $post = route('admin.work.tasks.subtasks.store', $parent);
        $this->assertCount(1, $this->html($parentDetail)->query('//a[@href="'.$create.'"]'));
        $form = $this->get($create)->assertOk();
        [$url, $native] = $this->form($form, 'data-work-subtask-form', ['_token', 'submission_id']);
        $this->assertSame($post, $url);
        $this->assertTrue(Str::isUuid($native['submission_id']));
        $choice = $this->html($form);
        $this->assertCount(1, $choice->query('//form[@data-work-subtask-form]//select[@name="is_required"]/option[@value="1"]'));
        $this->assertCount(1, $choice->query('//form[@data-work-subtask-form]//select[@name="is_required"]/option[@value="0"]'));
        $input = $native + [
            'title' => 'Required independently assigned child', 'assignee_id' => $childAssignee->id,
            'status' => 'in_progress', 'deadline_kind' => 'none', 'is_required' => '1',
        ];
        $withoutToken = $input;
        unset($withoutToken['_token']);
        $this->post($post, $withoutToken)->assertStatus(419);
        $this->assertDatabaseCount('work_task_subtasks', 0);
        $child = $this->idFrom($this->post($post, $input)->assertStatus(303));
        $childUrl = route('admin.work.tasks.show', $child);
        $this->post($post, $input)->assertStatus(303)->assertRedirect($childUrl);
        $this->post($post, array_replace($input, ['title' => 'Changed repeated child']))->assertStatus(409);
        $this->post($post, array_replace($input, ['is_required' => '0']))->assertStatus(409);
        $this->post(route('admin.work.tasks.subtasks.store', $otherParent), $input)->assertStatus(409);
        $rootReplay = $input;
        unset($rootReplay['is_required']);
        $this->post(route('admin.work.tasks.store', $project), $rootReplay)->assertStatus(409);
        $optional = $this->idFrom($this->post($post, $this->taskFields('Optional extra child') + ['is_required' => '0'])->assertStatus(303));
        $this->assertDatabaseCount('work_tasks', 5);
        $this->assertDatabaseCount('work_task_subtasks', 2);
        $this->assertDatabaseHas('work_tasks', ['id' => $child, 'project_id' => $project, 'assignee_user_id' => $childAssignee->id]);
        $this->assertDatabaseHas('work_task_subtasks', ['parent_task_id' => $parent, 'child_task_id' => $child, 'is_required' => true]);
        $this->assertDatabaseHas('work_task_subtasks', ['parent_task_id' => $parent, 'child_task_id' => $optional, 'is_required' => false]);
        $progress = $this->detail($parent)->assertOk()->assertViewHas('subtaskProgress', ['done' => 0, 'total' => 1]);
        $this->assertCount(1, $this->html($progress)->query('//*[@data-work-subtask-progress]'));
        $this->assertCount(2, $this->html($progress)->query('//*[@data-work-subtask-row]'));
        $this->assertProjectProgress($project, 0, 2);

        $this->actingAsInPortal($childAssignee);
        $this->detail($child)->assertOk()->assertSeeText('Required independently assigned child')->assertDontSee('Parent deliverable');
        $this->detail($parent)->assertNotFound();
        $this->detail($optional)->assertNotFound();
        $this->transition($child, 'complete')->assertStatus(303);

        $this->actingAsInPortal($parentAssignee);
        $scopedParent = $this->detail($parent)->assertOk()->assertDontSee('Required independently assigned child')->assertDontSee('Optional extra child');
        $scopedParent->assertViewHas('subtaskProgress', ['done' => 0, 'total' => 0]);
        $this->post($post, $this->taskFields('Unauthorized child'))->assertForbidden();

        $this->actingAsWithMfa($owner);
        $this->detail($parent)->assertOk()->assertViewHas('subtaskProgress', ['done' => 1, 'total' => 1]);
        $this->assertProjectProgress($project, 0, 2);
        $this->transition($parent, 'complete')->assertStatus(303);
        $this->assertProjectProgress($project, 1, 2);
        $this->post($post, array_replace($input, ['_token' => session()->token()]))->assertStatus(303)->assertRedirect($childUrl);
        $this->assertDatabaseHas('work_tasks', ['id' => $optional, 'status' => 'todo']);
        $this->assertDatabaseCount('work_tasks', 5);
        $this->assertDatabaseCount('work_task_subtasks', 2);
    }

    public function test_required_subtasks_cannot_be_added_during_review_or_after_completion(): void
    {
        $reviewer = $this->staff(User::ROLE_VIEWER);
        $this->actingAsWithMfa($this->staff(User::ROLE_EDITOR));
        $project = $this->project('Guarded parent fixtures');
        $done = $this->task($project, 'Completed parent', ['status' => 'in_progress']);
        $review = $this->task($project, 'Parent in review', ['status' => 'in_progress', 'reviewer_id' => $reviewer->id]);
        $cancelled = $this->task($project, 'Cancelled parent');
        $this->transition($done, 'complete')->assertStatus(303);
        $this->transition($review, 'submit_review')->assertStatus(303);
        $this->transition($cancelled, 'cancel', ['reason' => 'Cancelled example'])->assertStatus(303);
        foreach ([$done => 'done', $review => 'in_review', $cancelled => 'cancelled'] as $parent => $state) {
            $post = route('admin.work.tasks.subtasks.store', $parent);
            $this->post($post, $this->taskFields('New default required child'))->assertStatus(409);
            $this->assertDatabaseHas('work_tasks', ['id' => $parent, 'status' => $state, 'revision' => 2]);
        }
        $this->assertDatabaseCount('work_tasks', 3);
        $this->assertDatabaseCount('work_task_subtasks', 0);
        $this->assertDatabaseCount('work_task_transitions', 3);

        foreach ([$done, $cancelled] as $terminal) {
            $this->post(route('admin.work.tasks.subtasks.store', $terminal), $this->taskFields('Optional terminal child') + ['is_required' => '0'])->assertStatus(409);
        }
        $reviewForm = $this->get(route('admin.work.tasks.subtasks.create', $review))->assertOk();
        [$reviewPost, $fields] = $this->form($reviewForm, 'data-work-subtask-form', ['_token', 'submission_id', 'is_required']);
        $this->assertSame('0', $fields['is_required']);
        $optional = $this->idFrom($this->post($reviewPost, $fields + [
            'title' => 'Optional review child', 'status' => 'todo', 'deadline_kind' => 'none',
        ])->assertStatus(303));
        $this->assertDatabaseHas('work_task_subtasks', ['parent_task_id' => $review, 'child_task_id' => $optional, 'is_required' => false]);
        $this->transition($done, 'reopen', ['reason' => 'New required work was agreed.'])->assertStatus(303);
        $required = $this->idFrom($this->post(route('admin.work.tasks.subtasks.store', $done), $this->taskFields('New work after reopening'))->assertStatus(303));
        $this->assertDatabaseHas('work_task_subtasks', ['parent_task_id' => $done, 'child_task_id' => $required, 'is_required' => true]);
        $this->transition($required, 'cancel', ['reason' => 'Required work remains unfinished.'])->assertStatus(303);
        $this->detail($done)->assertOk()->assertViewHas('subtaskProgress', ['done' => 0, 'total' => 1]);
        $this->transition($done, 'complete')->assertStatus(409);
        $this->assertDatabaseHas('work_tasks', ['id' => $done, 'status' => 'in_progress']);
    }

    public function test_checklist_items_are_lightweight_revisioned_steps_with_independent_permissions(): void
    {
        $this->enableForgeryChecks();
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $reviewer = $this->staff(User::ROLE_VIEWER);
        $outside = $this->staff(User::ROLE_VIEWER);
        $this->actingAsWithMfa($owner);
        $project = $this->project('Checklist separation');
        $parent = $this->task($project, 'Checklist parent', ['assignee_id' => $assignee->id, 'reviewer_id' => $reviewer->id, 'status' => 'in_progress']);
        $other = $this->task($project, 'Separate task');
        $parentUrl = route('admin.work.tasks.show', $parent);
        $store = route('admin.work.tasks.checklist.store', $parent);

        $this->actingAsInPortal($assignee);
        $page = $this->detail($parent)->assertOk()->assertViewHas('checklistProgress', ['done' => 0, 'total' => 0]);
        [$url, $native] = $this->form($page, 'data-work-checklist-create', ['_token', 'submission_id']);
        $this->assertSame($store, $url);
        $this->assertTrue(Str::isUuid($native['submission_id']));
        $input = $native + ['title' => 'Verify the <example> wording'];
        $withoutToken = $input;
        unset($withoutToken['_token']);
        $this->post($store, $withoutToken)->assertStatus(419);
        $this->post($store, $input)->assertStatus(303)->assertRedirect($parentUrl);
        $this->post($store, $input)->assertStatus(303)->assertRedirect($parentUrl);
        $this->post($store, array_replace($input, ['title' => 'Altered checklist retry']))->assertStatus(409);
        $item = DB::table('work_task_checklist_items')->where('task_id', $parent)->sole();
        $this->assertSame($assignee->id, (int) $item->created_by);
        $this->assertSame(1, (int) $item->revision);
        $this->assertFalse((bool) $item->is_checked);
        $update = route('admin.work.tasks.checklist.update', [$parent, $item->id]);
        $page = $this->detail($parent)->assertOk()->assertViewHas('checklistProgress', ['done' => 0, 'total' => 1]);
        $page->assertSee($input['title'])->assertDontSee($input['title'], false);
        [$formUrl, $toggle] = $this->form($page, 'data-work-checklist-update', ['_token', '_method', 'checked', 'revision']);
        $this->assertSame($update, $formUrl);
        $this->assertSame('PATCH', $toggle['_method']);
        $this->assertSame('1', $toggle['revision']);
        $this->assertSame('1', $toggle['checked']);
        $this->post($formUrl, $toggle)->assertStatus(303)->assertRedirect($parentUrl);
        $this->assertDatabaseHas('work_task_checklist_items', ['id' => $item->id, 'is_checked' => true, 'revision' => 2]);

        $this->patch($update, ['_token' => session()->token(), 'checked' => '0', 'revision' => 1])->assertStatus(409);
        $this->patch($update, ['_token' => session()->token(), 'checked' => '1', 'revision' => 2])->assertStatus(303);
        $checked = $this->detail($parent)->assertOk()->assertViewHas('checklistProgress', ['done' => 1, 'total' => 1]);
        $this->assertCount(1, $this->html($checked)->query('//*[@data-work-checklist-progress]'));
        $this->assertCount(1, $this->html($checked)->query('//*[@data-work-checklist-row]'));
        $this->actingAsInPortal($reviewer);
        $readOnly = $this->detail($parent)->assertOk()->assertSee($input['title']);
        $this->assertCount(0, $this->html($readOnly)->query('//*[@data-work-checklist-create or @data-work-checklist-update]'));
        $this->patch($update, ['_token' => session()->token(), 'checked' => '0', 'revision' => 2])->assertForbidden();
        $this->post($store, ['_token' => session()->token(), 'title' => 'Reviewer cannot add', 'submission_id' => Str::uuid()->toString()])->assertForbidden();

        $this->actingAsInPortal($outside);
        $this->detail($parent)->assertNotFound()->assertDontSee($input['title']);
        $this->patch($update, ['_token' => session()->token(), 'checked' => '0', 'revision' => 2])->assertNotFound();
        $this->actingAsWithMfa($owner);
        $unknownContext = route('admin.work.tasks.checklist.update', [$other, $item->id]);
        $this->patch($unknownContext, ['_token' => session()->token(), 'checked' => '0', 'revision' => 2])->assertNotFound();
        $this->patch($update, ['_token' => session()->token(), 'checked' => '0', 'revision' => 2])->assertStatus(303);
        $this->assertDatabaseHas('work_task_checklist_items', ['id' => $item->id, 'is_checked' => false, 'revision' => 3]);
        $this->assertDatabaseHas('work_tasks', ['id' => $parent, 'status' => 'in_progress', 'revision' => 1]);
        $this->assertDatabaseCount('work_tasks', 2);
        $this->assertDatabaseCount('work_task_subtasks', 0);
        $this->assertDatabaseCount('work_task_transitions', 0);
        $this->assertDatabaseCount('work_task_checklist_items', 1);
    }

    private function enableForgeryChecks(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(string $title): string
    {
        return $this->idFrom($this->post(route('admin.work.projects.store'), [
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => $title,
        ])->assertStatus(303));
    }

    private function task(string $project, string $title, array $options = []): string
    {
        return $this->idFrom($this->post(route('admin.work.tasks.store', $project), array_replace($this->taskFields($title), $options))->assertStatus(303));
    }

    private function taskFields(string $title): array
    {
        return [
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => $title,
            'status' => 'todo', 'deadline_kind' => 'none',
        ];
    }

    private function idFrom(TestResponse $response): string
    {
        $id = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function detail(string $task): TestResponse
    {
        return $this->get(route('admin.work.tasks.show', $task));
    }

    private function transition(string $task, string $action, array $fields = []): TestResponse
    {
        $revision = DB::table('work_tasks')->where('id', $task)->value('revision');

        return $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => $action, 'revision' => $revision] + $fields, [
            'X-CSRF-TOKEN' => session()->token(),
        ]);
    }

    private function assertProjectProgress(string $project, int $done, int $total): void
    {
        $page = $this->get(route('admin.work.projects.show', $project))->assertOk()->assertViewHas('taskProgress', compact('done', 'total'));
        $xpath = $this->html($page);
        $this->assertCount(1, $xpath->query('//*[@data-work-project-progress]'));
        $this->assertStringContainsString($done.' of '.$total, $xpath->evaluate('normalize-space(//*[@data-work-project-progress])'));
    }

    private function form(TestResponse $page, string $marker, array $names): array
    {
        $html = $this->html($page);
        $forms = $html->query('//form[@'.$marker.']');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach ($names as $name) {
            $fields[$name] = $html->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $fields[$name]);
        }

        return [$form->getAttribute('action'), $fields];
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
