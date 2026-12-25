<?php

namespace Tests\Feature;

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

class WorkTaskDependenciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_links_and_removal_are_revisioned_and_do_not_edit_task_planning(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00:00', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $waiting = $this->task($this->project($owner, 'Campaign project'), 'Schedule the campaign', [
            'assignee_user_id' => $assignee->id, 'start_date' => '2026-12-20', 'deadline_kind' => 'date', 'due_on' => '2026-12-24',
        ]);
        $prerequisite = $this->task($this->project($owner, 'Creative project'), 'Approve creative concept', [
            'deadline_kind' => 'date', 'due_on' => '2026-12-20',
        ]);
        $this->actingAsWithMfa($owner);
        $taskUrl = route('admin.work.tasks.show', $waiting);
        $add = route('admin.work.tasks.dependencies.store', $waiting);
        $remove = route('admin.work.tasks.dependencies.destroy', [$waiting, $prerequisite]);
        $initial = $this->get($taskUrl)->assertOk();
        $this->assertFalse($initial->viewData('task')->waiting_on_prerequisite);
        $before = $this->planning($waiting);
        $fields = $this->formFields($initial, $add, ['_token', 'revision']);
        $this->assertSame('1', $fields['revision']);
        $this->assertCount(1, $this->html($initial)->query('//form[@action="'.$add.'"]//*[@name="prerequisite_id"]'));
        $this->post($add, ['revision' => 1, 'prerequisite_id' => $prerequisite])->assertStatus(419);
        $this->post($add, $fields + ['prerequisite_id' => $prerequisite])->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_task_dependencies', ['task_id' => $waiting, 'prerequisite_task_id' => $prerequisite]);
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'revision' => 2]);

        $this->post($add, ['_token' => session()->token(), 'revision' => 2, 'prerequisite_id' => $prerequisite])->assertStatus(303);
        $this->postJson($add, ['revision' => 1, 'prerequisite_id' => $prerequisite], $this->csrf())->assertStatus(409);
        $this->deleteJson($remove, ['revision' => 1], $this->csrf())->assertStatus(409);
        $this->assertDatabaseCount('work_task_dependencies', 1);
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'revision' => 2]);

        $linked = $this->get($taskUrl)->assertOk()->assertSeeText('Approve creative concept')
            ->assertSeeText('Planned start conflicts with this unfinished prerequisite.');
        $this->assertTrue($linked->viewData('task')->waiting_on_prerequisite);
        $this->assertSame([$prerequisite], $linked->viewData('prerequisites')->pluck('id')->all());
        $this->assertCount(1, $this->html($linked)->query('//*[@data-work-dependency-waiting]'));
        $this->assertCount(1, $this->html($linked)->query('//*[@data-work-dependency-conflict]'));
        $backLink = $this->detail($prerequisite)->assertOk()->assertSeeText('Schedule the campaign');
        $this->assertSame([$waiting], $backLink->viewData('dependents')->pluck('id')->all());
        $this->complete($waiting, 2)->assertStatus(409);
        $this->assertEquals($before, $this->planning($waiting));

        $delete = $this->formFields($linked, $remove, ['_token', '_method', 'revision']);
        $this->assertSame('DELETE', $delete['_method']);
        $this->assertSame('2', $delete['revision']);
        $this->post($remove, $delete)->assertStatus(303)->assertRedirect($taskUrl);
        $this->delete($remove, ['_token' => session()->token(), 'revision' => 3])->assertStatus(303);
        $this->assertDatabaseCount('work_task_dependencies', 0);
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'revision' => 3]);
        $this->assertEquals($before, $this->planning($waiting));
        $cleared = $this->get($taskUrl)->assertOk();
        $this->assertFalse($cleared->viewData('task')->waiting_on_prerequisite);
        $this->assertCount(0, $cleared->viewData('prerequisites'));
        $this->assertCount(0, $this->html($cleared)->query('//*[@data-work-dependency-waiting or @data-work-dependency-conflict]'));
        $this->complete($waiting, 3)->assertStatus(303);
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'status' => 'done', 'revision' => 4]);
        $this->assertDatabaseHas('work_tasks', ['id' => $prerequisite, 'status' => 'in_progress', 'revision' => 1]);
        $this->link($waiting, $prerequisite, 4)->assertStatus(409);
        $history = DB::table('work_task_activity')->where('task_id', $waiting)->whereIn('action', ['dependency_added', 'dependency_removed'])
            ->orderBy('revision')->get();
        $this->assertSame([
            [2, $owner->id, 'dependency_added', ['prerequisite_id' => ['old' => null, 'new' => $prerequisite]]],
            [3, $owner->id, 'dependency_removed', ['prerequisite_id' => ['old' => $prerequisite, 'new' => null]]],
        ], $history->map(static fn ($entry): array => [
            (int) $entry->revision, (int) $entry->actor_user_id, $entry->action, json_decode($entry->changes, true, flags: JSON_THROW_ON_ERROR),
        ])->all());
        $this->assertDatabaseCount('work_task_dependencies', 0);
    }

    public function test_self_and_transitive_dependency_cycles_are_rejected_without_changing_existing_edges(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $first = $this->project($owner, 'First process');
        $a = $this->task($first, 'First step');
        $other = $this->project($owner, 'Second process');
        $b = $this->task($other, 'Second step');
        $c = $this->task($other, 'Third step');
        $d = $this->task($other, 'Fourth step');
        $this->actingAsWithMfa($owner);
        $this->link($a, $b)->assertStatus(303);
        $this->link($b, $c)->assertStatus(303);
        $this->link($c, $d)->assertStatus(303);
        $before = DB::table('work_task_dependencies')->orderBy('task_id')->get()->all();
        $this->link($d, $a)->assertUnprocessable()->assertJsonValidationErrors('prerequisite_id');
        $this->link($a, $a, 2)->assertUnprocessable()->assertJsonValidationErrors('prerequisite_id');
        $this->assertEquals($before, DB::table('work_task_dependencies')->orderBy('task_id')->get()->all());
        $this->assertDatabaseCount('work_task_activity', 3);
        foreach ([$a, $b, $c] as $revised) {
            $this->assertDatabaseHas('work_tasks', ['id' => $revised, 'status' => 'in_progress', 'revision' => 2]);
        }
        $this->assertDatabaseHas('work_tasks', ['id' => $d, 'status' => 'in_progress', 'revision' => 1]);
        $this->assertDatabaseMissing('work_task_dependencies', ['task_id' => $d, 'prerequisite_task_id' => $a]);
        $this->assertDatabaseMissing('work_task_dependencies', ['task_id' => $a, 'prerequisite_task_id' => $a]);
        $this->complete($d, 1)->assertStatus(303);
        $this->assertFalse($this->detail($c)->assertOk()->viewData('task')->waiting_on_prerequisite);
        $this->assertEquals($before, DB::table('work_task_dependencies')->orderBy('task_id')->get()->all());

        $required = $this->task($first, 'Required completion step');
        $optional = $this->task($first, 'Optional completion step');
        DB::table('work_task_subtasks')->insert([
            ['parent_task_id' => $a, 'child_task_id' => $required, 'is_required' => true],
            ['parent_task_id' => $a, 'child_task_id' => $optional, 'is_required' => false],
        ]);
        $this->link($required, $a)->assertUnprocessable()->assertJsonValidationErrors('prerequisite_id');
        $this->assertDatabaseMissing('work_task_dependencies', ['task_id' => $required, 'prerequisite_task_id' => $a]);
        $this->assertDatabaseHas('work_tasks', ['id' => $required, 'revision' => 1]);
        $this->assertDatabaseCount('work_task_activity', 3);
        $this->link($optional, $a)->assertStatus(303);
        $this->assertDatabaseHas('work_task_dependencies', ['task_id' => $optional, 'prerequisite_task_id' => $a]);
        $this->assertDatabaseHas('work_tasks', ['id' => $optional, 'revision' => 2]);
        $this->assertDatabaseCount('work_task_subtasks', 2);
    }

    public function test_linked_tasks_must_be_independently_visible_and_hidden_titles_are_never_disclosed(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $waitingAssignee = $this->staff(User::ROLE_VIEWER);
        $prerequisiteAssignee = $this->staff(User::ROLE_VIEWER);
        $otherOwner = $this->staff(User::ROLE_EDITOR);
        $waiting = $this->task($this->project($owner, 'Waiting project'), 'Visible downstream deliverable', ['assignee_user_id' => $waitingAssignee->id]);
        $hidden = $this->task($this->project($owner, 'Restricted prerequisite project'), 'Confidential prerequisite title', ['assignee_user_id' => $prerequisiteAssignee->id]);
        $unreadable = $this->task($this->project($otherOwner, 'Unrelated project'), 'Unrelated private task');
        $foreign = Workspace::query()->create(['slug' => 'dependency-foreign-tenant', 'name' => 'Foreign workspace']);
        $foreignTask = $this->task($this->project($owner, 'Foreign project', $foreign->id), 'Foreign dependency');
        $this->actingAsWithMfa($owner);
        $this->link($waiting, $unreadable)->assertNotFound()->assertDontSee('Unrelated private task');
        $this->link($waiting, $foreignTask)->assertNotFound()->assertDontSee('Foreign dependency');
        $this->assertDatabaseCount('work_task_dependencies', 0);
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'revision' => 1]);
        $this->link($waiting, $hidden)->assertStatus(303);

        $this->actingAsInPortal($waitingAssignee);
        $downstream = $this->detail($waiting)->assertOk()->assertDontSee('Restricted prerequisite project')->assertDontSee('Confidential prerequisite title');
        $this->assertTrue($downstream->viewData('task')->waiting_on_prerequisite);
        $this->assertCount(0, $downstream->viewData('prerequisites'));
        $this->assertCount(1, $this->html($downstream)->query('//*[@data-work-dependency-waiting]'));
        $this->assertCount(1, $this->html($downstream)->query('//*[@data-work-dependency-hidden]'));
        $this->detail($hidden)->assertNotFound()->assertDontSee('Confidential prerequisite title');
        $this->link($waiting, $unreadable, 2)->assertForbidden();
        $this->complete($waiting, 2)->assertStatus(409)->assertDontSee('Confidential prerequisite title');

        $this->actingAsInPortal($prerequisiteAssignee);
        $upstream = $this->detail($hidden)->assertOk()->assertDontSee('Visible downstream deliverable');
        $this->assertCount(0, $upstream->viewData('dependents'));
        $this->assertDatabaseHas('work_tasks', ['id' => $waiting, 'revision' => 2, 'status' => 'in_progress']);
        $this->assertDatabaseCount('work_task_dependencies', 1);
    }

    public function test_planned_start_warnings_respect_utc_dates_and_ignore_completed_prerequisites(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Dhaka');
        $this->beforeApplicationDestroyed(static fn () => date_default_timezone_set($originalTimezone));
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:59:45', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR);
        $project = $this->project($owner, 'Scheduling boundary fixtures');
        $today = $this->task($project, 'Starts on the UTC date', ['start_date' => '2026-12-15']);
        $tomorrow = $this->task($project, 'Starts on the next UTC date', ['start_date' => '2026-12-16']);
        $clear = $this->task($project, 'Can start after completed work', ['start_date' => '2026-12-14']);
        $exactDate = $this->task($project, 'Calendar due date', ['deadline_kind' => 'date', 'due_on' => '2026-12-16']);
        $sameUtcDay = $this->task($project, 'Timed before UTC midnight', [
            'deadline_kind' => 'time', 'due_at' => '2026-12-15 23:59:59', 'due_timezone' => 'UTC',
        ]);
        $dueInPast = $this->task($project, 'Unfinished past its due date', ['deadline_kind' => 'date', 'due_on' => '2026-12-14']);
        $undated = $this->task($project, 'No deadline');
        $done = $this->task($project, 'Completed prerequisite', ['status' => 'done', 'deadline_kind' => 'date', 'due_on' => '2026-12-16']);
        $cases = [
            $today => [$dueInPast => true, $undated => true, $sameUtcDay => true],
            $tomorrow => [$exactDate => true, $sameUtcDay => false, $undated => false, $done => false],
            $clear => [$done => false],
        ];
        foreach ($cases as $task => $expectations) {
            foreach ($expectations as $prerequisite => $conflict) {
                DB::table('work_task_dependencies')->insert(['task_id' => $task, 'prerequisite_task_id' => $prerequisite]);
            }
        }
        $this->actingAsWithMfa($owner);
        foreach ($cases as $task => $expectations) {
            $page = $this->detail($task)->assertOk();
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
            $this->assertSame($task !== $clear, $page->viewData('task')->waiting_on_prerequisite);
            $this->assertEquals($expectations, $page->viewData('prerequisites')->pluck('planned_conflict', 'id')->all());
            $warnings = $this->html($page)->query('//*[@data-work-dependency-conflict]');
            $this->assertCount(count(array_filter($expectations)), $warnings);
        }
        $this->assertDatabaseCount('work_task_dependencies', 8);
        $this->assertDatabaseCount('work_task_transitions', 0);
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
            'title' => $title, 'status' => 'in_progress', 'deadline_kind' => 'none',
            'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ], $values));

        return $id;
    }

    private function link(string $task, string $prerequisite, int $revision = 1): TestResponse
    {
        return $this->postJson(route('admin.work.tasks.dependencies.store', $task), [
            'revision' => $revision, 'prerequisite_id' => $prerequisite,
        ], $this->csrf());
    }

    private function complete(string $task, int $revision): TestResponse
    {
        return $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'complete', 'revision' => $revision], $this->csrf());
    }

    private function csrf(): array
    {
        return ['X-CSRF-TOKEN' => session()->token()];
    }

    private function detail(string $task): TestResponse
    {
        return $this->get(route('admin.work.tasks.show', $task));
    }

    private function planning(string $id): object
    {
        return DB::table('work_tasks')->where('id', $id)->first(['status', 'assignee_user_id', 'start_date', 'deadline_kind', 'due_on', 'due_at', 'due_timezone']);
    }

    private function formFields(TestResponse $page, string $url, array $names): array
    {
        $xpath = $this->html($page);
        $forms = $xpath->query('//form[@action="'.$url.'"]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach ($names as $name) {
            $fields[$name] = $xpath->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $fields[$name]);
        }

        return $fields;
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
