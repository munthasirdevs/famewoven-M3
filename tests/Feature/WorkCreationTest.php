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

class WorkCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_project_and_task_forms_require_csrf_and_retries_return_the_original_record(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR);
        $this->actingAsWithMfa($owner);

        $index = $this->get(route('admin.work.index'))->assertOk();
        $this->assertTrue($index->headers->hasCacheControlDirective('no-store'));
        $this->assertCount(1, $this->html($index)->query('//*[@data-work-index]//a[@href="'.route('admin.work.projects.create').'"]'));
        $projectForm = $this->get(route('admin.work.projects.create'))->assertOk();
        $projectFields = $this->formFields($projectForm, 'data-work-project-form', route('admin.work.projects.store'));
        $projectPayload = $projectFields + ['title' => 'Creator campaign project', 'description' => 'A project for example work.'];
        $noToken = $projectPayload;
        unset($noToken['_token']);
        $this->post(route('admin.work.projects.store'), $noToken)->assertStatus(419);
        $this->assertDatabaseCount('work_projects', 0);
        $projectResult = $this->post(route('admin.work.projects.store'), $projectPayload)->assertStatus(303);
        $project = $this->redirectId($projectResult);
        $projectUrl = route('admin.work.projects.show', $project);
        $projectResult->assertRedirect($projectUrl);
        $this->post(route('admin.work.projects.store'), $projectPayload)->assertStatus(303)->assertRedirect($projectUrl);
        $this->post(route('admin.work.projects.store'), array_replace($projectPayload, ['title' => 'Changed retry']))->assertStatus(409);
        $this->assertDatabaseCount('work_projects', 1);
        $this->assertDatabaseHas('work_projects', [
            'id' => $project, 'workspace_id' => Workspace::defaultId(), 'owner_user_id' => $owner->id,
            'created_by' => $owner->id, 'title' => $projectPayload['title'],
        ]);
        $this->get($projectUrl)->assertOk()->assertSeeText($projectPayload['title'])->assertSeeText($owner->name);

        $taskForm = $this->get(route('admin.work.tasks.create', $project))->assertOk();
        $taskStore = route('admin.work.tasks.store', $project);
        $taskFields = $this->formFields($taskForm, 'data-work-task-form', $taskStore);
        $taskPayload = $taskFields + ['title' => 'Write creator brief', 'status' => 'backlog', 'deadline_kind' => 'none'];
        $noToken = $taskPayload;
        unset($noToken['_token']);
        $this->post($taskStore, $noToken)->assertStatus(419);
        $this->assertDatabaseCount('work_tasks', 0);
        $record = $this->post($taskStore, $taskPayload)->assertStatus(303);
        $task = $this->redirectId($record);
        $taskUrl = route('admin.work.tasks.show', $task);
        $record->assertRedirect($taskUrl);
        $this->post($taskStore, $taskPayload)->assertStatus(303)->assertRedirect($taskUrl);
        $this->post($taskStore, array_replace($taskPayload, ['status' => 'todo']))->assertStatus(409);
        $this->assertDatabaseCount('work_tasks', 1);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $task, 'project_id' => $project, 'created_by' => $owner->id, 'assignee_user_id' => null,
            'title' => $taskPayload['title'], 'status' => 'backlog', 'deadline_kind' => 'none',
            'due_on' => null, 'due_at' => null, 'due_timezone' => null,
        ]);
        $detail = $this->get($taskUrl)->assertOk()->assertSeeText($taskPayload['title']);
        $this->assertTrue($detail->headers->hasCacheControlDirective('no-store'));
        $this->assertCount(0, $this->html($detail)->query('//*[@data-work-task]//*[@data-work-assignment-warning]'));
    }

    public function test_date_only_and_timed_deadlines_are_distinct_and_saved_warnings_are_nonblocking(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        $owner = $this->staff(User::ROLE_ADMIN);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $this->actingAsWithMfa($owner);
        $project = $this->createProject('Scheduled work');

        $dateTask = $this->createTask($project, [
            'title' => 'Review scheduled work', 'status' => 'todo', 'start_date' => '2026-12-18',
            'deadline_kind' => 'date', 'due_date' => '2026-12-17',
        ]);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $dateTask, 'assignee_user_id' => null, 'start_date' => '2026-12-18',
            'deadline_kind' => 'date', 'due_on' => '2026-12-17', 'due_at' => null, 'due_timezone' => null,
        ]);
        $datePage = $this->get(route('admin.work.tasks.show', $dateTask))->assertOk();
        $datePage->assertSeeText('The deadline is earlier than the start date.')->assertSeeText('This active task is unassigned.');
        $dateHtml = $this->html($datePage);
        $this->assertCount(1, $dateHtml->query('//*[@data-work-task]//*[@data-work-schedule-warning]'));
        $this->assertCount(1, $dateHtml->query('//*[@data-work-task]//*[@data-work-assignment-warning]'));

        $timed = $this->createTask($project, [
            'title' => 'Deliver scheduled work', 'status' => 'in_progress', 'assignee_id' => $assignee->id,
            'start_date' => '2026-12-17', 'deadline_kind' => 'time', 'due_date' => '2026-12-17', 'due_time' => '23:45',
        ]);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $timed, 'assignee_user_id' => $assignee->id, 'deadline_kind' => 'time',
            'due_on' => null, 'due_at' => '2026-12-17 23:45:00', 'due_timezone' => 'UTC',
        ]);
        $timedPage = $this->get(route('admin.work.tasks.show', $timed))->assertOk();
        $timedPage->assertSeeText($assignee->name)->assertSeeText('23:45 UTC');
        $this->assertCount(0, $this->html($timedPage)->query('//*[@data-work-task]//*[@data-work-schedule-warning or @data-work-assignment-warning]'));
        $this->assertDatabaseCount('work_tasks', 2);
    }

    public function test_work_is_scoped_to_the_workspace_and_visible_to_owners_and_assigned_staff(): void
    {
        $index = route('admin.work.index');
        $this->get($index)->assertRedirect(route('admin.login'));
        $owner = $this->staff(User::ROLE_EDITOR, 'Example project owner');
        $assigned = $this->staff(User::ROLE_VIEWER);
        $unrelated = $this->staff(User::ROLE_EDITOR);
        $administrator = $this->staff(User::ROLE_ADMIN);
        $administrator->grantWorkspaceRole('client');

        $this->actingAsWithMfa($owner);
        $projectPurpose = 'Private launch planning notes reserved for project managers.';
        $taskDescription = 'Instructions for the assigned brief.';
        $project = $this->createProject('Private launch project', $projectPurpose);
        $secondProject = $this->createProject('Unrelated launch project');
        $assignedTask = $this->createTask($project, ['title' => 'Assigned private brief', 'description' => $taskDescription, 'assignee_id' => $assigned->id]);
        $unassignedTask = $this->createTask($project, ['title' => 'Other private planning']);
        $projectUrl = route('admin.work.projects.show', $project);
        $taskUrl = route('admin.work.tasks.show', $assignedTask);
        $otherTaskUrl = route('admin.work.tasks.show', $unassignedTask);
        $this->get($projectUrl)->assertOk()->assertSeeText('Assigned private brief')->assertSeeText('Other private planning')->assertSeeText($projectPurpose);
        $this->get(route('admin.work.tasks.show', ['task' => $assignedTask, 'project_id' => $secondProject]))
            ->assertOk()->assertSeeText('Private launch project')->assertDontSee('Unrelated launch project');

        $this->actingAsInPortal($assigned);
        $indexPage = $this->get($index)->assertOk()->assertSeeText('Private launch project')->assertSeeText($owner->name)
            ->assertDontSee('Unrelated launch project')->assertDontSee($projectPurpose);
        $projectPage = $this->get($projectUrl)->assertOk()->assertSeeText('Assigned private brief')->assertSeeText($owner->name)
            ->assertDontSee('Other private planning')->assertDontSee($projectPurpose);
        $taskPage = $this->get($taskUrl)->assertOk()->assertSeeText('Assigned private brief')->assertSeeText('Private launch project')
            ->assertSeeText($taskDescription)->assertDontSee($projectPurpose);
        $this->assertNull($indexPage->viewData('projects')->firstWhere('id', $project)->description ?? null);
        $this->assertNull($projectPage->viewData('project')->description ?? null);
        $this->assertNull($taskPage->viewData('project')->description ?? null);
        $this->assertSame($owner->name, $taskPage->viewData('project')->owner_name);
        $this->get($otherTaskUrl)->assertNotFound();
        $this->get(route('admin.work.projects.create'))->assertForbidden();
        $this->post(route('admin.work.tasks.store', $project), $this->taskPayload(['title' => 'Unauthorized task']))->assertForbidden();

        $this->actingAsWithMfa($unrelated);
        $this->get($index)->assertOk()->assertDontSee('Private launch project');
        $this->get($projectUrl)->assertNotFound();
        $this->post(route('admin.work.tasks.store', $project), $this->taskPayload(['title' => 'Unauthorized task']))->assertNotFound();

        $this->actingAsWithMfa($administrator);
        $this->get($projectUrl)->assertOk()->assertSeeText('Other private planning')->assertSeeText($projectPurpose);
        $this->actingAsInPortal($administrator, Portal::Client);
        $this->get($projectUrl)->assertForbidden()->assertDontSee('Private launch project');

        $foreign = Workspace::query()->create(['slug' => 'other-work-tenant', 'name' => 'Other work tenant']);
        DB::table('work_projects')->where('id', $project)->update(['workspace_id' => $foreign->id]);
        $this->actingAsWithMfa($administrator);
        $this->get($index.'?workspace_id='.$foreign->id)->assertOk()->assertDontSee('Private launch project');
        $this->get($projectUrl)->assertNotFound()->assertDontSee('Private launch project');
        $this->get($taskUrl)->assertNotFound()->assertDontSee('Assigned private brief');
        $this->assertDatabaseCount('work_projects', 2);
        $this->assertDatabaseCount('work_tasks', 2);
    }

    public function test_invalid_context_and_inactive_or_foreign_assignees_are_rejected_without_creating_work(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $active = $this->staff(User::ROLE_EDITOR, 'Selectable active editor');
        $suspended = User::factory()->create(['name' => 'Ineligible suspended editor', 'role' => User::ROLE_EDITOR, 'status' => 'suspended']);
        $outside = User::factory()->create(['name' => 'Ineligible outside editor', 'role' => 'client', 'status' => 'active']);
        $foreign = Workspace::query()->create(['slug' => 'foreign-assignee-tenant', 'name' => 'Foreign assignee tenant']);
        $foreign->memberships()->create(['user_id' => $outside->id, 'role' => User::ROLE_EDITOR]);
        $external = User::factory()->create(['name' => 'Ineligible external client', 'role' => 'client', 'status' => 'active']);
        $this->actingAsWithMfa($owner);
        $this->postJson(route('admin.work.projects.store'), ['submission_id' => Str::uuid()->toString(), 'title' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertDatabaseCount('work_projects', 0);
        $project = $this->createProject('Validate work inputs');
        $taskStore = route('admin.work.tasks.store', $project);
        $form = $this->get(route('admin.work.tasks.create', $project))->assertOk();
        $form->assertSeeText($active->name)->assertDontSee($suspended->name)->assertDontSee($outside->name)->assertDontSee($external->name);

        $invalid = [
            [['title' => ''], 'title'],
            [['status' => 'completed'], 'status'],
            [['start_date' => '2026-02-31'], 'start_date'],
            [['deadline_kind' => 'date'], 'due_date'],
            [['deadline_kind' => 'time', 'due_date' => '2026-12-10'], 'due_time'],
            [['deadline_kind' => 'time', 'due_date' => '2026-12-10', 'due_time' => '25:00'], 'due_time'],
            [['assignee_id' => $suspended->id], 'assignee_id'],
            [['assignee_id' => $outside->id], 'assignee_id'],
            [['assignee_id' => $external->id], 'assignee_id'],
        ];
        foreach ($invalid as [$overrides, $error]) {
            $this->postJson($taskStore, $this->taskPayload($overrides))->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->postJson(route('admin.work.tasks.store', Str::uuid()->toString()), $this->taskPayload())->assertNotFound();
        $this->assertDatabaseCount('work_projects', 1);
        $this->assertDatabaseCount('work_tasks', 0);
    }

    private function staff(string $role, string $name = 'Example staff'): User
    {
        return User::factory()->create(['name' => $name, 'role' => $role, 'status' => 'active']);
    }

    private function createProject(string $title, ?string $description = null): string
    {
        $created = $this->post(route('admin.work.projects.store'), [
            'submission_id' => Str::uuid()->toString(), 'title' => $title, 'description' => $description,
        ])->assertStatus(303);

        return $this->redirectId($created);
    }

    private function createTask(string $project, array $fields): string
    {
        $created = $this->post(route('admin.work.tasks.store', $project), $this->taskPayload($fields))->assertStatus(303);

        return $this->redirectId($created);
    }

    private function taskPayload(array $overrides = []): array
    {
        return array_replace([
            'submission_id' => Str::uuid()->toString(), 'title' => 'Example task', 'status' => 'backlog', 'deadline_kind' => 'none',
        ], $overrides);
    }

    private function redirectId(TestResponse $response): string
    {
        $id = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function formFields(TestResponse $response, string $marker, string $action): array
    {
        $html = $this->html($response);
        $forms = $html->query('//form[@'.$marker.']');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame($action, $form->getAttribute('action'));
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $token = $html->evaluate('string(.//input[@name="_token"]/@value)', $form);
        $submission = $html->evaluate('string(.//input[@name="submission_id"]/@value)', $form);
        $this->assertNotEmpty($token);
        $this->assertTrue(Str::isUuid($submission));

        return ['_token' => $token, 'submission_id' => $submission];
    }

    private function html(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
