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

class WorkTaskViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_board_calendar_and_my_work_apply_the_same_filters_and_visibility(): void
    {
        $editor = $this->staff(User::ROLE_EDITOR);
        $owner = $this->staff(User::ROLE_ADMIN);
        $other = $this->staff(User::ROLE_EDITOR);
        $project = $this->project($editor, 'Scoped production');
        $separate = $this->project($editor, 'Unrelated production');
        $foreignWorkspace = Workspace::query()->create(['slug' => 'task-views-other', 'name' => 'Other task workspace']);
        $foreign = $this->project($owner, 'Foreign project', $foreignWorkspace->id);

        $matching = ['assignee_user_id' => $editor->id, 'priority' => 'high', 'status' => 'todo'];
        $first = $this->task($project, 'First assigned deadline', $matching + ['deadline_kind' => 'date', 'due_on' => '2026-12-12']);
        $second = $this->task($project, 'Second assigned deadline', $matching + [
            'deadline_kind' => 'time', 'due_at' => '2026-12-12 23:59:00', 'due_timezone' => 'UTC',
        ]);
        $differentPriority = $this->task($project, 'Different priority', array_replace($matching, ['priority' => 'normal']) + [
            'deadline_kind' => 'date', 'due_on' => '2026-12-12',
        ]);
        $ownProjectOtherAssignee = $this->task($project, 'Assigned to another editor', array_replace($matching, ['assignee_user_id' => $other->id]) + [
            'deadline_kind' => 'date', 'due_on' => '2026-12-12',
        ]);
        $this->task($project, 'Outside the due day', $matching + ['deadline_kind' => 'date', 'due_on' => '2026-12-13']);
        $this->task($separate, 'Other project task', $matching + ['deadline_kind' => 'date', 'due_on' => '2026-12-12']);
        $hidden = $this->task($foreign, 'Another workspace task', $matching + ['deadline_kind' => 'date', 'due_on' => '2026-12-12']);

        $this->actingAsWithMfa($editor);
        $filters = ['project' => $project, 'status' => 'todo', 'priority' => 'high', 'due_from' => '2026-12-12', 'due_to' => '2026-12-12'];
        foreach (['list', 'board', 'calendar', 'mine'] as $view) {
            $dateContext = $view === 'calendar' ? ['month' => '2026-12'] : [];
            $assigneeContext = $view === 'mine' ? [] : ['assignee' => $editor->id];
            $page = $this->get($this->browse(['view' => $view] + $filters + $dateContext + $assigneeContext))->assertOk();
            $this->assertPrivateNoStore($page);
            $this->assertEqualsCanonicalizing([$first, $second], $this->taskIds($page), $view);
            $dom = $this->html($page);
            $root = '//*[@data-work-task-index and @data-work-view="'.$view.'"]';
            $this->assertCount(1, $dom->query($root.'//*[@data-work-views]//a[@aria-current="page"]'));
            foreach ([$first, $second] as $id) {
                $this->assertCount(1, $dom->query($root.'//a[@href="'.route('admin.work.tasks.show', $id).'"]'));
            }
            $page->assertDontSee('Another workspace task')->assertDontSee('Assigned to another editor');
        }

        $list = $this->get($this->browse(['project' => $project]))->assertOk();
        $this->assertContains($ownProjectOtherAssignee, $this->taskIds($list));
        $mine = $this->get($this->browse(['view' => 'mine', 'project' => $project]))->assertOk();
        $this->assertContains($differentPriority, $this->taskIds($mine));
        $this->assertNotContains($ownProjectOtherAssignee, $this->taskIds($mine));
        $this->assertNotContains($hidden, $this->taskIds($mine));
        $this->getJson($this->browse(['project' => $foreign]))->assertUnprocessable()->assertJsonValidationErrors('project')
            ->assertDontSee('Foreign project');
        $this->getJson($this->browse(['assignee' => $owner->id]))->assertUnprocessable()->assertJsonValidationErrors('assignee');

        $owner->grantWorkspaceRole('client');
        $this->actingAsWithMfa($owner);
        $this->actingAsInPortal($owner, Portal::Client);
        $this->get($this->browse(['view' => 'board']))->assertForbidden()->assertDontSee('First assigned deadline');
    }

    public function test_calendar_dates_and_overdue_use_utc_without_rounding_an_exact_deadline_to_a_day(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:59:00', 'UTC'));
        $staff = $this->staff(User::ROLE_ADMIN);
        $this->actingAsWithMfa($staff);
        $project = $this->project($staff, 'UTC reporting project');
        $active = ['status' => 'in_progress'];
        $yesterday = $this->task($project, 'Yesterday date', $active + ['deadline_kind' => 'date', 'due_on' => '2026-12-14']);
        $today = $this->task($project, 'Today date', $active + ['deadline_kind' => 'date', 'due_on' => '2026-12-15']);
        $elapsed = $this->task($project, 'Elapsed moment', $active + [
            'deadline_kind' => 'time', 'due_at' => '2026-12-15 00:00:00', 'due_timezone' => 'UTC',
        ]);
        $exact = $this->task($project, 'Current moment', $active + [
            'deadline_kind' => 'time', 'due_at' => '2026-12-15 00:01:00', 'due_timezone' => 'UTC',
        ]);
        $undated = $this->task($project, 'Undated task', $active);
        $previousMonthMoment = $this->task($project, 'Prior UTC month', $active + [
            'deadline_kind' => 'time', 'due_at' => '2026-11-30 23:55:00', 'due_timezone' => 'UTC',
        ]);

        $overdueUrl = $this->browse(['project' => $project, 'overdue' => '1', 'sort' => 'due']);
        $this->assertSame([$previousMonthMoment], $this->taskIds($this->get($overdueUrl)->assertOk()));
        $this->travelTo(CarbonImmutable::parse('2026-12-15 00:01:00', 'UTC'));
        $overdue = $this->get($overdueUrl)->assertOk();
        $this->assertSame([$previousMonthMoment, $yesterday, $elapsed], $this->taskIds($overdue));
        $this->assertSame([true, true, true], $overdue->viewData('tasks')->pluck('overdue')->all());
        $this->assertNotContains($exact, $this->taskIds($overdue));
        $this->assertNotContains($today, $this->taskIds($overdue));
        $this->assertNotContains($undated, $this->taskIds($overdue));

        $calendar = $this->get($this->browse(['view' => 'calendar', 'project' => $project, 'month' => '2026-12']))->assertOk();
        $this->assertEqualsCanonicalizing([$yesterday, $today, $elapsed, $exact], $this->taskIds($calendar));
        $xpath = $this->html($calendar);
        $day = '//*[@data-work-calendar-date="2026-12-15"]';
        foreach ([$today, $elapsed, $exact] as $task) {
            $this->assertCount(1, $xpath->query($day.'//a[@href="'.route('admin.work.tasks.show', $task).'"]'));
        }
        $this->getJson($this->browse(['view' => 'calendar', 'month' => '2026-13']))->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    public function test_saved_filters_are_personal_and_only_used_through_an_explicit_apply_link(): void
    {
        $first = $this->staff(User::ROLE_ADMIN);
        $second = $this->staff(User::ROLE_ADMIN);
        $project = $this->project($first, 'Preference project');
        $this->actingAsWithMfa($first);
        $created = $this->post(route('admin.work.tasks.store', $project), [
            'submission_id' => Str::uuid()->toString(), 'title' => 'Matching personal filter',
            'priority' => 'high', 'status' => 'todo', 'deadline_kind' => 'none',
        ])->assertStatus(303);
        $matching = basename(parse_url($created->headers->get('Location'), PHP_URL_PATH));
        $this->assertDatabaseHas('work_tasks', ['id' => $matching, 'priority' => 'high', 'revision' => 1]);
        $other = $this->task($project, 'Other task unaffected by filtering');
        $filters = ['view' => 'board', 'project' => $project, 'priority' => 'high', 'status' => 'todo'];
        $outside = Workspace::query()->create(['slug' => 'work-preferences-other', 'name' => 'Other preference workspace']);
        DB::table('work_task_preferences')->insert([
            'workspace_id' => $outside->id, 'user_id' => $first->id, 'filters' => json_encode(['view' => 'mine'], JSON_THROW_ON_ERROR),
        ]);
        $filtered = $this->get($this->browse($filters))->assertOk();
        $this->assertSame([$matching], $this->taskIds($filtered));
        $filtered->assertViewHas('savedFilters', null);
        $saveUrl = route('admin.work.tasks.filters');
        $this->assertCount(1, $this->html($filtered)->query('//form[@data-work-save-filters and @action="'.$saveUrl.'"]'));
        $this->post($saveUrl, $filters)->assertStatus(303);
        $this->assertDatabaseHas('work_task_preferences', ['workspace_id' => Workspace::defaultId(), 'user_id' => $first->id]);

        $default = $this->get($this->browse())->assertOk()->assertViewHas('taskView', 'list');
        $this->assertEqualsCanonicalizing([$matching, $other], $this->taskIds($default));
        foreach ($filters as $key => $value) {
            $this->assertSame($value, $default->viewData('savedFilters')[$key]);
        }
        $link = $this->html($default)->query('//a[@data-work-apply-saved-filters]');
        $this->assertCount(1, $link);
        $applied = $this->get($link->item(0)->getAttribute('href'))->assertOk()->assertViewHas('taskView', 'board');
        $this->assertSame([$matching], $this->taskIds($applied));

        $this->actingAsWithMfa($second);
        $otherDefault = $this->get($this->browse())->assertOk()->assertViewHas('savedFilters', null);
        $this->assertEqualsCanonicalizing([$matching, $other], $this->taskIds($otherDefault));
        $this->assertCount(0, $this->html($otherDefault)->query('//a[@data-work-apply-saved-filters]'));
        $this->assertDatabaseMissing('work_task_preferences', ['user_id' => $second->id]);
        $this->assertDatabaseHas('work_tasks', ['id' => $other, 'status' => 'backlog', 'priority' => 'normal', 'revision' => 1]);
    }

    public function test_native_board_moves_require_authority_and_reject_stale_revisions(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignedEditor = $this->staff(User::ROLE_EDITOR);
        $admin = $this->staff(User::ROLE_ADMIN);
        $project = $this->project($owner, 'Editable board project');
        $task = $this->task($project, 'Move this card', ['assignee_user_id' => $assignedEditor->id]);
        $board = $this->browse(['view' => 'board', 'project' => $project]);
        $move = route('admin.work.tasks.status', $task);
        $this->actingAsWithMfa($assignedEditor);
        $assignedBoard = $this->get($board)->assertOk();
        $this->assertSame([$task], $this->taskIds($assignedBoard));
        $this->assertCount(0, $this->html($assignedBoard)->query('//form[@data-work-status-form]'));
        $this->patch($move, ['_token' => session()->token(), 'status' => 'todo', 'revision' => 1])->assertNotFound();

        $this->actingAsWithMfa($owner);
        $page = $this->get($board)->assertOk();
        $forms = $this->html($page)->query('//form[@data-work-status-form]');
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $formAction = $form->getAttribute('action');
        $this->assertSame(parse_url($move, PHP_URL_PATH), parse_url($formAction, PHP_URL_PATH));
        $formXPath = new DOMXPath($form->ownerDocument);
        $csrf = $formXPath->evaluate('string(.//input[@name="_token"]/@value)', $form);
        $revision = $formXPath->evaluate('string(.//input[@name="revision"]/@value)', $form);
        $this->assertNotEmpty($csrf);
        $this->assertSame('1', $revision);
        $this->assertSame('PATCH', $formXPath->evaluate('string(.//input[@name="_method"]/@value)', $form));
        $this->post($formAction, ['_method' => 'PATCH', 'status' => 'todo', 'revision' => $revision])->assertStatus(419);
        $this->post($formAction, ['_method' => 'PATCH', '_token' => $csrf, 'status' => 'todo', 'revision' => $revision])->assertStatus(303);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'status' => 'todo', 'revision' => 2]);

        $this->actingAsWithMfa($admin);
        $this->patch($move, ['_token' => session()->token(), 'status' => 'in_progress', 'revision' => 1])->assertStatus(409);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'status' => 'todo', 'revision' => 2]);
        $this->patchJson($move, ['status' => 'completed', 'revision' => 2], ['X-CSRF-TOKEN' => session()->token()])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patch($move, ['_token' => session()->token(), 'status' => 'in_progress', 'revision' => 2])->assertStatus(303);
        $this->patch($move, ['_token' => session()->token(), 'status' => 'in_progress', 'revision' => 3])->assertStatus(303);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'status' => 'in_progress', 'revision' => 3]);
        $this->assertDatabaseCount('work_tasks', 1);
        $this->actingAsWithMfa($owner);
        $fresh = $this->get($board)->assertOk();
        $column = '//*[@data-work-board-column="in_progress"]';
        $this->assertCount(1, $this->html($fresh)->query($column.'//a[@href="'.route('admin.work.tasks.show', $task).'"]'));
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(User $owner, string $title, ?int $workspace = null): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => $workspace ?? Workspace::defaultId(), 'owner_user_id' => $owner->id,
            'created_by' => $owner->id, 'title' => $title, 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function task(string $project, string $title, array $values = []): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert(array_replace([
            'id' => $id, 'project_id' => $project, 'created_by' => DB::table('work_projects')->where('id', $project)->value('created_by'),
            'title' => $title, 'status' => 'backlog', 'deadline_kind' => 'none',
            'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ], $values));

        return $id;
    }

    private function browse(array $filters = []): string
    {
        return route('admin.work.tasks.index', $filters);
    }

    private function taskIds(TestResponse $page): array
    {
        return $page->viewData('tasks')->pluck('id')->all();
    }

    private function assertPrivateNoStore(TestResponse $page): void
    {
        $this->assertTrue($page->headers->hasCacheControlDirective('private'));
        $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
