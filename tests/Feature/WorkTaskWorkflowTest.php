<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkTaskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_work_moves_through_rejection_approval_and_reopening_with_immutable_history(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR, 'Project owner fixture');
        $assignee = $this->staff(User::ROLE_VIEWER, 'Task assignee fixture');
        $reviewer = $this->staff(User::ROLE_VIEWER, 'Task reviewer fixture');
        $admin = $this->staff(User::ROLE_ADMIN, 'Unassigned administrator fixture');
        $this->actingAsWithMfa($owner);
        $privatePurpose = 'Private project purpose for management.';
        $project = $this->project('Review delivery project', $privatePurpose);
        $task = $this->task($project, 'Reviewable delivery', ['assignee_id' => $assignee->id, 'reviewer_id' => $reviewer->id]);
        $this->task($project, 'Private unrelated sibling');
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'review_required' => true, 'reviewer_user_id' => $reviewer->id]);
        $detail = route('admin.work.tasks.show', $task);

        $this->actingAsInPortal($assignee);
        $this->transition($task, 'start', 1)->assertStatus(303)->assertRedirect($detail);
        $this->transition($task, 'complete', 2)->assertStatus(409);
        $submit = $this->get($detail)->assertOk()->assertSeeText($reviewer->name);
        [$action, $fields] = $this->form($submit, 'submit_review', 2);
        $this->assertSame(route('admin.work.tasks.transition', $task), $action);
        $withoutCsrf = $fields;
        unset($withoutCsrf['_token']);
        $this->post($action, $withoutCsrf)->assertStatus(419);
        $this->post($action, $fields)->assertStatus(303)->assertRedirect($detail);
        $this->assertTask($task, 'in_review', 3);

        foreach ([$assignee, $owner, $admin] as $actor) {
            $this->actingAsWithMfa($actor);
            $this->transition($task, 'approve_review', 3)->assertForbidden();
        }
        $this->assertDatabaseCount('work_task_transitions', 2);

        $this->actingAsInPortal($reviewer);
        $reviewPage = $this->get($detail)->assertOk()->assertSeeText('Reviewable delivery')->assertSeeText('Review delivery project')
            ->assertDontSee($privatePurpose)->assertDontSee('Private unrelated sibling');
        $this->assertNull($reviewPage->viewData('project')->description);
        $projectPage = $this->get(route('admin.work.projects.show', $project))->assertOk()->assertSeeText('Reviewable delivery')
            ->assertSeeText($owner->name)->assertDontSee('Private unrelated sibling')->assertDontSee($privatePurpose);
        $this->assertNull($projectPage->viewData('project')->description);
        $this->transition($task, 'request_changes', 3, ['reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $reason = 'Please refine the <delivery draft> before resubmitting.';
        [$rejectUrl, $reject] = $this->form($reviewPage, 'request_changes', 3);
        $this->post($rejectUrl, $reject + ['reason' => $reason])->assertStatus(303)->assertRedirect($detail);
        $this->assertTask($task, 'in_progress', 4);

        $this->actingAsInPortal($assignee);
        $this->get($detail)->assertOk()->assertSee($reason)->assertDontSee($reason, false);
        $this->transition($task, 'submit_review', 4)->assertStatus(303)->assertRedirect($detail);
        $this->actingAsInPortal($reviewer);
        $this->transition($task, 'approve_review', 3)->assertStatus(409);
        $this->assertTask($task, 'in_review', 5);
        $this->transition($task, 'approve_review', 5)->assertStatus(303)->assertRedirect($detail);
        $this->assertTask($task, 'done', 6);

        $this->actingAsWithMfa($owner);
        $reopenReason = 'A new requirement was agreed with the project manager.';
        $this->transition($task, 'reopen', 6)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->transition($task, 'reopen', 6, ['reason' => $reopenReason])->assertStatus(303)->assertRedirect($detail);
        $this->assertTask($task, 'in_progress', 7);
        $expected = [
            [2, $assignee->id, 'start', 'todo', 'in_progress', null],
            [3, $assignee->id, 'submit_review', 'in_progress', 'in_review', null],
            [4, $reviewer->id, 'request_changes', 'in_review', 'in_progress', $reason],
            [5, $assignee->id, 'submit_review', 'in_progress', 'in_review', null],
            [6, $reviewer->id, 'approve_review', 'in_review', 'done', null],
            [7, $owner->id, 'reopen', 'done', 'in_progress', $reopenReason],
        ];
        $history = DB::table('work_task_transitions')->where('task_id', $task)->orderBy('revision')->get();
        $this->assertSame($expected, $history->map(static fn ($entry): array => [
            (int) $entry->revision, (int) $entry->actor_user_id, $entry->action, $entry->old_status, $entry->new_status, $entry->reason,
        ])->all());
        $this->assertSame(6, $history->whereNotNull('created_at')->count());
        $historyPage = $this->get($detail)->assertOk()->assertSee($reason)->assertSeeText($reopenReason);
        $xpath = $this->html($historyPage);
        $this->assertCount(6, $xpath->query('//*[@data-work-task-history]//*[@data-work-task-history-entry]'));
        $this->assertCount(1, $xpath->query('//*[@data-work-task-history-entry and @data-work-history-action="approve_review"]'));
        $this->assertTrue($historyPage->headers->hasCacheControlDirective('no-store'));
    }

    public function test_completion_is_blocked_until_required_subtasks_and_prerequisites_are_done(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR, 'Completion guard owner');
        $this->actingAsWithMfa($owner);
        $project = $this->project('Completion guarded project');
        $upstreamProject = $this->project('Prerequisite project');
        $parent = $this->task($project, 'Guarded parent task', ['status' => 'in_progress']);
        $required = $this->task($project, 'Required unfinished child', ['status' => 'in_progress']);
        $optional = $this->task($project, 'Optional unfinished child', ['status' => 'in_progress']);
        $prerequisite = $this->task($upstreamProject, 'Open prerequisite', ['status' => 'in_progress']);
        $subtasks = [
            ['parent_task_id' => $parent, 'child_task_id' => $required, 'is_required' => true],
            ['parent_task_id' => $parent, 'child_task_id' => $optional, 'is_required' => false],
        ];
        DB::table('work_task_subtasks')->insert($subtasks);
        $dependency = ['task_id' => $parent, 'prerequisite_task_id' => $prerequisite];
        DB::table('work_task_dependencies')->insert($dependency);

        $this->transition($parent, 'complete', 1)->assertStatus(409);
        foreach ([$parent, $required, $optional, $prerequisite] as $task) {
            $this->assertTask($task, 'in_progress', 1);
        }
        $this->assertDatabaseCount('work_task_transitions', 0);
        $this->transition($required, 'complete', 1)->assertStatus(303);
        $this->transition($parent, 'complete', 1)->assertStatus(409);
        $this->assertTask($parent, 'in_progress', 1);
        $this->assertTask($prerequisite, 'in_progress', 1);
        $this->assertDatabaseCount('work_task_transitions', 1);
        $this->transition($prerequisite, 'complete', 1)->assertStatus(303);
        $this->transition($parent, 'complete', 1)->assertStatus(303);
        $this->assertTask($parent, 'done', 2);
        $this->assertTask($required, 'done', 2);
        $this->assertTask($prerequisite, 'done', 2);
        $this->assertTask($optional, 'in_progress', 1);
        foreach ($subtasks as $subtask) {
            $this->assertDatabaseHas('work_task_subtasks', $subtask);
        }
        $this->assertDatabaseHas('work_task_dependencies', $dependency);
        $this->assertDatabaseCount('work_task_transitions', 3);
    }

    public function test_a_manual_block_requires_a_valid_account_and_explicit_resolution(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR, 'Manual blocker owner');
        $blocker = $this->staff(User::ROLE_VIEWER, 'Active unblock contact');
        $suspended = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended']);
        $this->actingAsWithMfa($owner);
        $task = $this->task($this->project('Manually blocked project'), 'Blocked delivery', ['status' => 'in_progress']);
        $reason = 'Waiting for the example asset handoff.';
        $this->transition($task, 'block', 1, ['reason' => $reason, 'blocker_user_id' => $suspended->id])
            ->assertUnprocessable()->assertJsonValidationErrors('blocker_user_id');
        $this->transition($task, 'block', 1, ['blocker_user_id' => $blocker->id])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->transition($task, 'block', 1, ['reason' => $reason, 'blocker_user_id' => $blocker->id])->assertStatus(303);
        $this->assertTask($task, 'blocked', 2, ['blocker_user_id' => $blocker->id, 'block_reason' => $reason]);
        $this->get(route('admin.work.tasks.show', $task))->assertOk()->assertSeeText($blocker->name)->assertSeeText($reason);
        $this->transition($task, 'complete', 2)->assertStatus(409);
        $this->transition($task, 'unblock', 2)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertTask($task, 'blocked', 2, ['blocker_user_id' => $blocker->id, 'block_reason' => $reason]);
        $this->assertDatabaseCount('work_task_transitions', 1);

        $resolution = 'The handoff was confirmed in the project.';
        $this->transition($task, 'unblock', 2, ['reason' => $resolution])->assertStatus(303);
        $this->assertTask($task, 'in_progress', 3, ['blocker_user_id' => null, 'block_reason' => null]);
        $this->transition($task, 'complete', 3)->assertStatus(303);
        $this->assertTask($task, 'done', 4);
        $this->assertDatabaseHas('work_task_transitions', [
            'task_id' => $task, 'revision' => 3, 'actor_user_id' => $owner->id, 'action' => 'unblock',
            'old_status' => 'blocked', 'new_status' => 'in_progress', 'reason' => $resolution,
        ]);
        $this->assertDatabaseCount('work_task_transitions', 3);
    }

    public function test_review_authority_is_local_to_the_task_workspace_and_admin_portal(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR, 'Tenant owner fixture');
        $reviewer = $this->staff(User::ROLE_VIEWER, 'Dual portal reviewer fixture');
        $reviewer->grantWorkspaceRole('client');
        $unrelated = $this->staff(User::ROLE_EDITOR, 'Unrelated editor fixture');
        $superAdmin = $this->staff(User::ROLE_SUPER_ADMIN, 'Review override fixture');
        $this->actingAsWithMfa($owner);
        $project = $this->project('Authorization project');
        $task = $this->task($project, 'Restricted review subject', ['status' => 'in_progress', 'reviewer_id' => $reviewer->id]);
        $this->transition($task, 'submit_review', 1)->assertStatus(303);
        $this->actingAsWithMfa($unrelated);
        $this->get(route('admin.work.tasks.show', $task))->assertNotFound()->assertDontSee('Restricted review subject');
        $this->transition($task, 'approve_review', 2)->assertNotFound()->assertDontSee('Restricted review subject');
        $this->actingAsInPortal($reviewer, Portal::Client);
        $this->transition($task, 'approve_review', 2)->assertForbidden()->assertDontSee('Restricted review subject');
        $this->assertTask($task, 'in_review', 2);
        $this->assertDatabaseCount('work_task_transitions', 1);

        $this->actingAsWithMfa($superAdmin);
        $this->transition($task, 'approve_review', 2)->assertStatus(303);
        $this->assertTask($task, 'done', 3);
        $this->assertDatabaseHas('work_task_transitions', ['task_id' => $task, 'revision' => 3, 'actor_user_id' => $superAdmin->id, 'action' => 'approve_review']);
        $other = Workspace::query()->create(['slug' => 'workflow-other-tenant', 'name' => 'Other work tenant']);
        DB::table('work_projects')->where('id', $project)->update(['workspace_id' => $other->id]);
        $this->get(route('admin.work.tasks.show', $task))->assertNotFound()->assertDontSee('Restricted review subject');
        $this->transition($task, 'reopen', 3, ['reason' => 'Another request'])->assertNotFound();
        $this->assertTask($task, 'done', 3);
        $this->assertDatabaseCount('work_task_transitions', 2);
    }

    private function staff(string $role, string $name): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'name' => $name]);
    }

    private function project(string $title, ?string $description = null): string
    {
        $response = $this->post(route('admin.work.projects.store'), [
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => $title, 'description' => $description,
        ])->assertStatus(303);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    private function task(string $project, string $title, array $options = []): string
    {
        $response = $this->post(route('admin.work.tasks.store', $project), array_replace([
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => $title,
            'status' => 'todo', 'deadline_kind' => 'none',
        ], $options))->assertStatus(303);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    private function transition(string $task, string $action, int $revision, array $extra = []): TestResponse
    {
        return $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => $action, 'revision' => $revision] + $extra, [
            'X-CSRF-TOKEN' => session()->token(),
        ]);
    }

    private function assertTask(string $task, string $status, int $revision, array $extra = []): void
    {
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'status' => $status, 'revision' => $revision] + $extra);
    }

    private function form(TestResponse $page, string $action, int $revision): array
    {
        $html = $this->html($page);
        $forms = $html->query('//form[@data-work-transition-form and @data-work-transition-action="'.$action.'"]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach (['_token', '_method', 'action', 'revision'] as $name) {
            $fields[$name] = $html->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
        }
        $this->assertNotEmpty($fields['_token']);
        $this->assertSame('PATCH', $fields['_method']);
        $this->assertSame($action, $fields['action']);
        $this->assertSame((string) $revision, $fields['revision']);

        return [$form->getAttribute('action'), $fields];
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
