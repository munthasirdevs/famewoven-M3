<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkProjectLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_requires_finished_work_and_preserves_read_only_staff_and_client_history(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC');
        $this->travelTo($start);
        $manager = $this->account(User::ROLE_ADMIN);
        $client = $this->account('client');
        $this->actingAsWithMfa($manager);
        $project = $this->createProject('Private archive project');
        $done = $this->createTask($project, 'Private completed task');
        $cancelled = $this->createTask($project, 'Cancelled production task', 'todo');
        $projectUrl = route('admin.work.projects.show', $project);
        $taskUrl = route('admin.work.tasks.show', $done);
        $clientTaskUrl = route('portal.client.work.tasks.show', $done);
        $clientComments = route('portal.client.work.tasks.comments.store', $done);
        $staffComments = route('admin.work.tasks.comments.store', $done);
        $closedReply = ['submission_id' => Str::uuid()->toString(), 'body' => 'Reply attempted after archiving.'];

        $this->get($projectUrl)->assertOk()->assertViewHas('projectState', 'active')->assertViewHas('canArchiveProject', false);
        $rejected = $this->lifecycle($project, 'archive', 1, 'Initial archive attempt')->assertStatus(409);
        $this->assertPrivateNoStore($rejected);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 1, 'archived_at' => null]);
        $this->assertDatabaseCount('work_project_events', 0);

        $this->patch(route('admin.work.tasks.transition', $done), ['action' => 'complete', 'revision' => 1])->assertStatus(303);
        $this->patch(route('admin.work.tasks.transition', $cancelled), [
            'action' => 'cancel', 'revision' => 1, 'reason' => 'Removed from the agreed work.',
        ])->assertStatus(303);
        $this->post(route('admin.work.tasks.shares.store', $done), [
            'revision' => 2, 'client_user_id' => $client->id,
            'client_title' => 'Client deliverable', 'client_summary' => 'Completed agreed work.',
        ])->assertStatus(303);
        $this->post($staffComments, [
            'submission_id' => Str::uuid()->toString(), 'body' => 'Historical internal work discussion.',
        ])->assertStatus(303);
        $this->actingAsInPortal($client, Portal::Client);
        $this->post($clientComments, [
            'submission_id' => Str::uuid()->toString(), 'body' => 'Historical client reply.',
        ])->assertStatus(303);

        $tasksBefore = DB::table('work_tasks')->where('project_id', $project)->orderBy('id')->get()->all();
        $this->actingAsWithMfa($manager);
        $this->get($projectUrl)->assertOk()->assertViewHas('canArchiveProject', true);
        $archivedAt = $start->addMinute();
        $this->travelTo($archivedAt);
        $this->lifecycle($project, 'archive', 1, 'Archive completed delivery')->assertStatus(303)->assertRedirect($projectUrl);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 2, 'archived_at' => $archivedAt->toDateTimeString()]);
        $this->assertDatabaseHas('work_project_events', [
            'project_id' => $project, 'revision' => 2, 'actor_user_id' => $manager->id, 'action' => 'archive',
            'old_state' => 'active', 'new_state' => 'archived', 'reason' => 'Archive completed delivery', 'created_at' => $archivedAt->toDateTimeString(),
        ]);

        $archivedList = route('admin.work.index', ['project_state' => 'archived']);
        $live = $this->get(route('admin.work.index'))->assertOk()->assertDontSee('Private archive project')->assertSee($archivedList);
        $this->assertSame([], $live->viewData('projects')->pluck('id')->all());
        $archive = $this->get($archivedList)->assertOk()->assertSeeText('Private archive project')->assertViewHas('showArchived', true);
        $this->assertSame([$project], $archive->viewData('projects')->pluck('id')->all());
        $this->get($projectUrl)->assertOk()->assertViewHas('projectState', 'archived')->assertViewHas('canCreateTask', false)
            ->assertSeeText('Archive completed delivery')->assertSeeText('Private completed task')->assertSeeText('Cancelled production task');

        $historical = $this->get($taskUrl)->assertOk()->assertSeeText('Historical internal work discussion.')
            ->assertSeeText('Historical client reply.')->assertDontSee('data-work-comment-form', false)
            ->assertDontSee('data-work-transition-form', false);
        $this->assertSame([], $historical->viewData('task')->available_actions);
        $this->get(route('admin.work.tasks.create', $project))->assertStatus(409);
        $this->postJson(route('admin.work.tasks.store', $project), $this->taskInput('A new task while archived'))->assertStatus(409);
        $this->patchJson(route('admin.work.tasks.transition', $done), [
            'action' => 'reopen', 'revision' => 3, 'reason' => 'Attempted archived edit.',
        ])->assertStatus(409);
        $this->postJson($staffComments, $closedReply)->assertStatus(409);

        $this->actingAsInPortal($client, Portal::Client);
        $this->get($clientTaskUrl)->assertOk()->assertSeeText('Client deliverable')->assertSeeText('Historical client reply.')
            ->assertDontSee('Private archive project')->assertDontSee('Historical internal work discussion.')
            ->assertDontSee('data-client-work-comment-form', false);
        $this->postJson($clientComments, $closedReply)->assertStatus(409);
        $this->assertEquals($tasksBefore, DB::table('work_tasks')->where('project_id', $project)->orderBy('id')->get()->all());
        $this->assertDatabaseCount('work_task_transitions', 2);
        $this->assertDatabaseCount('work_task_client_shares', 1);
        $this->assertDatabaseCount('work_task_comments', 2);
        $this->assertDatabaseCount('work_project_events', 1);

        $this->actingAsWithMfa($manager);
        $this->lifecycle($project, 'restore', 2, 'Resume access to delivered work')->assertStatus(303)->assertRedirect($projectUrl);
        $this->get(route('admin.work.index'))->assertOk()->assertSeeText('Private archive project');
        $this->get($archivedList)->assertOk()->assertDontSee('Private archive project');
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 3, 'archived_at' => null, 'paused_at' => null]);
        $this->actingAsInPortal($client, Portal::Client);
        $this->post($clientComments, $closedReply)->assertStatus(303)->assertRedirect($clientTaskUrl);
        $this->assertDatabaseCount('work_task_comments', 3);
    }

    public function test_authorized_managers_use_current_revision_and_archive_retains_the_original_pause(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $start = CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC');
        $this->travelTo($start);
        $owner = $this->account(User::ROLE_EDITOR);
        $administrator = $this->account(User::ROLE_ADMIN);
        $project = $this->seedProject($owner, 'Production pause and restore');
        $projectUrl = route('admin.work.projects.show', $project);
        $lifecycle = route('admin.work.projects.lifecycle', $project);
        $ownerBrowser = $this->persistBrowser($owner);
        $adminBrowser = $this->persistBrowser($administrator);
        $this->assertNotSame($ownerBrowser, $adminBrowser);

        $this->useBrowser($ownerBrowser);
        $ownerForm = $this->lifecycleForm($this->get($projectUrl)->assertOk(), $lifecycle, 'pause');
        $this->useBrowser($adminBrowser);
        $adminForm = $this->lifecycleForm($this->get($projectUrl)->assertOk(), $lifecycle, 'archive');
        $this->assertSame('1', $ownerForm['revision']);
        $this->assertSame('1', $adminForm['revision']);
        $this->assertNotSame($ownerForm['_token'], $adminForm['_token']);

        $this->useBrowser($ownerBrowser);
        $this->post($lifecycle, ['_method' => 'PATCH', 'action' => 'pause', 'revision' => 1, 'reason' => 'No CSRF token'])->assertStatus(419);
        $this->patchJson($lifecycle, ['action' => 'pause', 'revision' => 1], ['X-CSRF-TOKEN' => $ownerForm['_token']])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->post($lifecycle, $ownerForm + ['reason' => 'Waiting for client availability'])->assertStatus(303)->assertRedirect($projectUrl);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 2, 'paused_at' => $start->toDateTimeString()]);

        $this->travelTo($start->addMinute());
        $this->useBrowser($adminBrowser);
        $this->post($lifecycle, $adminForm + ['reason' => 'Stale archive form'])->assertStatus(409);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 2, 'archived_at' => null, 'paused_at' => $start->toDateTimeString()]);
        $this->assertDatabaseCount('work_project_events', 1);
        $currentArchive = $this->lifecycleForm($this->get($projectUrl)->assertOk()->assertViewHas('projectState', 'paused'), $lifecycle, 'archive');
        $this->assertSame('2', $currentArchive['revision']);
        $this->post($lifecycle, $currentArchive + ['reason' => 'Move finished work into archive'])->assertStatus(303);
        $this->lifecycle($project, 'archive', 3, 'Duplicate archive action', $adminForm['_token'])->assertStatus(303);
        $this->lifecycle($project, 'resume', 3, 'Attempt to resume while archived', $adminForm['_token'])->assertStatus(409);
        $this->assertDatabaseCount('work_project_events', 2);
        $this->assertDatabaseHas('work_projects', [
            'id' => $project, 'revision' => 3, 'paused_at' => $start->toDateTimeString(), 'archived_at' => $start->addMinute()->toDateTimeString(),
        ]);

        $this->travelTo($start->addMinutes(2));
        $this->useBrowser($ownerBrowser);
        $restore = $this->lifecycleForm($this->get($projectUrl)->assertOk()->assertViewHas('projectState', 'archived'), $lifecycle, 'restore');
        $this->post($lifecycle, $restore + ['reason' => 'Bring archived delivery back'])->assertStatus(303);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 4, 'paused_at' => $start->toDateTimeString(), 'archived_at' => null]);
        $this->travelTo($start->addMinutes(3));
        $resume = $this->lifecycleForm($this->get($projectUrl)->assertOk()->assertViewHas('projectState', 'paused'), $lifecycle, 'resume');
        $this->post($lifecycle, $resume + ['reason' => 'Client confirmed availability'])->assertStatus(303);
        $this->lifecycle($project, 'resume', 5, 'Same current active state', $ownerForm['_token'])->assertStatus(303);
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 5, 'paused_at' => null, 'archived_at' => null]);
        $history = DB::table('work_project_events')->where('project_id', $project)->orderBy('revision')->get();
        $this->assertSame([2, 3, 4, 5], $history->pluck('revision')->all());
        $this->assertSame(['pause', 'archive', 'restore', 'resume'], $history->pluck('action')->all());
        $this->assertSame(['active', 'paused', 'archived', 'paused'], $history->pluck('old_state')->all());
        $this->assertSame(['paused', 'archived', 'paused', 'active'], $history->pluck('new_state')->all());
        $this->assertSame([$owner->id, $administrator->id, $owner->id, $owner->id], $history->pluck('actor_user_id')->all());
        $this->assertSame([
            'Waiting for client availability', 'Move finished work into archive', 'Bring archived delivery back', 'Client confirmed availability',
        ], $history->pluck('reason')->all());
        $this->assertSame([
            $start->toDateTimeString(), $start->addMinute()->toDateTimeString(),
            $start->addMinutes(2)->toDateTimeString(), $start->addMinutes(3)->toDateTimeString(),
        ], $history->pluck('created_at')->all());
    }

    public function test_lifecycle_management_is_workspace_scoped_and_projects_have_no_delete_action(): void
    {
        $owner = $this->account(User::ROLE_EDITOR);
        $otherEditor = $this->account(User::ROLE_EDITOR);
        $viewer = $this->account(User::ROLE_VIEWER);
        $admin = $this->account(User::ROLE_ADMIN);
        $client = $this->account('client');
        $client->grantWorkspaceRole(User::ROLE_ADMIN);
        $project = $this->seedProject($owner, 'Authorized production project');
        DB::table('work_tasks')->where('project_id', $project)->update(['assignee_user_id' => $otherEditor->id]);
        $externalWorkspace = Workspace::query()->create(['slug' => 'project-lifecycle-foreign', 'name' => 'Other lifecycle workspace']);
        $foreign = $this->seedProject($owner, 'Foreign production project', $externalWorkspace->id);
        $url = route('admin.work.projects.show', $project);
        $reason = 'Attempted state change';

        $this->actingAsWithMfa($otherEditor);
        $this->get($url)->assertOk()->assertViewHas('canManageProjectState', false)->assertSeeText('Previously completed work');
        $this->lifecycle($project, 'archive', 1, $reason)->assertNotFound()->assertDontSee('Authorized production project');
        $this->actingAsInPortal($viewer);
        $this->lifecycle($project, 'archive', 1, $reason)->assertForbidden();
        $this->actingAsInPortal($client, Portal::Client);
        $this->get($url)->assertForbidden();
        $this->lifecycle($project, 'archive', 1, $reason)->assertForbidden();
        $this->actingAsWithMfa($admin);
        $this->lifecycle($foreign, 'archive', 1, $reason)->assertNotFound()->assertDontSee('Foreign production project');
        $this->assertDatabaseCount('work_project_events', 0);

        $this->actingAsWithMfa($owner);
        $this->lifecycle($project, 'permanent_delete', 1, $reason)->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->lifecycle($project, 'archive', 1, 'Preserve completed activity')->assertStatus(303);
        $this->deleteJson($url)->assertStatus(405);
        $this->deleteJson(route('admin.work.projects.lifecycle', $project))->assertStatus(405);

        $this->actingAsWithMfa($otherEditor);
        $this->get($url)->assertOk()->assertViewHas('projectState', 'archived')->assertDontSee('Preserve completed activity');
        $this->lifecycle($project, 'restore', 2, $reason)->assertNotFound();
        $this->actingAsInPortal($client, Portal::Client);
        $this->lifecycle($project, 'restore', 2, $reason)->assertForbidden();
        $this->assertDatabaseHas('work_projects', ['id' => $project, 'revision' => 2]);
        $this->assertDatabaseHas('work_projects', ['id' => $foreign, 'revision' => 1, 'archived_at' => null]);
        $this->assertDatabaseCount('work_project_events', 1);
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function createProject(string $title): string
    {
        $response = $this->post(route('admin.work.projects.store'), ['submission_id' => Str::uuid()->toString(), 'title' => $title])->assertStatus(303);

        return Str::afterLast($response->headers->get('Location'), '/');
    }

    private function createTask(string $project, string $title, string $status = 'in_progress'): string
    {
        $response = $this->post(route('admin.work.tasks.store', $project), $this->taskInput($title, $status))->assertStatus(303);

        return Str::afterLast($response->headers->get('Location'), '/');
    }

    private function taskInput(string $title, string $status = 'in_progress'): array
    {
        return ['title' => $title, 'status' => $status, 'submission_id' => Str::uuid()->toString(), 'deadline_kind' => 'none'];
    }

    private function seedProject(User $owner, string $title, ?int $workspace = null): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => $workspace ?? Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => $title, 'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $task = Str::uuid()->toString();
        DB::table('work_tasks')->insert([
            'id' => $task, 'project_id' => $id, 'title' => 'Previously completed work', 'status' => 'done', 'deadline_kind' => 'none',
            'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $task), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function lifecycle(string $project, string $action, int $revision, string $reason, ?string $csrf = null): TestResponse
    {
        return $this->patchJson(route('admin.work.projects.lifecycle', $project), compact('action', 'revision', 'reason'),
            $csrf === null ? [] : ['X-CSRF-TOKEN' => $csrf]);
    }

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    private function persistBrowser(User $user): string
    {
        $this->useBrowser()->actingAsWithMfa($user);
        $this->app['auth']->guard('web')->login($user);
        session()->save();
        $cookie = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $cookie, 'user_id' => $user->id]);

        return $cookie;
    }

    private function useBrowser(?string $cookie = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($cookie);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }

    private function lifecycleForm(TestResponse $page, string $url, string $action): array
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $list = $xpath->query('//form[@data-work-project-lifecycle-form and @action="'.$url.'" and @data-work-project-action="'.$action.'"]');
        $this->assertCount(1, $list);
        $form = $list->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach (['_token', '_method', 'action', 'revision'] as $name) {
            $fields[$name] = $xpath->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $fields[$name]);
        }
        $this->assertSame('PATCH', $fields['_method']);
        $this->assertSame($action, $fields['action']);
        $this->assertCount(1, $xpath->query('.//textarea[@name="reason" and @required and @maxlength="1000"]', $form));

        return $fields;
    }
}
