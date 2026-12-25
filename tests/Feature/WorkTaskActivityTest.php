<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkTaskActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_activity_shows_real_before_and_after_changes_with_current_audience_scope(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 14:35:27', 'UTC'));
        $owner = $this->account(User::ROLE_EDITOR, 'Managing editor fixture');
        $administrator = $this->account(User::ROLE_ADMIN, 'Workspace administrator fixture');
        $viewer = $this->account(User::ROLE_VIEWER, 'Assigned viewer fixture');
        $client = $this->account('client', 'Client contact fixture');
        $task = $this->task($this->project($owner, 'Activity project'), 'Activity subject');
        $prerequisite = $this->task($this->project($owner, 'Private prerequisite project'), 'Private prerequisite title');
        $staffDetail = route('admin.work.tasks.show', $task);

        $this->actingAsWithMfa($owner);
        $this->patchJson(route('admin.work.tasks.assignment', $task), ['revision' => 1, 'assignee_id' => $viewer->id])->assertStatus(303);
        $this->actingAsWithMfa($administrator);
        $this->patchJson(route('admin.work.tasks.schedule.update', $task), [
            'revision' => 2, 'start_date' => '2026-12-16', 'deadline_kind' => 'time', 'due_date' => '2026-12-22', 'due_time' => '21:30',
        ])->assertStatus(303);
        $this->actingAsInPortal($viewer);
        $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'start', 'revision' => 3])->assertStatus(303);
        $this->actingAsWithMfa($owner);
        $this->postJson(route('admin.work.tasks.dependencies.store', $task), ['revision' => 4, 'prerequisite_id' => $prerequisite])->assertStatus(303);
        $this->deleteJson(route('admin.work.tasks.dependencies.destroy', [$task, $prerequisite]), ['revision' => 5])->assertStatus(303);
        $this->actingAsWithMfa($administrator);
        $this->postJson(route('admin.work.tasks.shares.store', $task), [
            'revision' => 6, 'client_user_id' => $client->id, 'client_title' => 'Curated share title marker',
            'client_summary' => 'Curated share summary marker',
        ])->assertStatus(303);
        $grant = DB::table('work_task_client_shares')->where('task_id', $task)->sole()->id;

        $adminPage = $this->get($staffDetail)->assertOk();
        $this->assertTrue($adminPage->headers->hasCacheControlDirective('no-store'));
        $events = $adminPage->viewData('activities')->keyBy('action');
        $this->assertSame([7, 6, 5, 3, 2], $events->pluck('revision')->all());
        $this->assertEvent($events['assignment_changed'], $owner->name, [['label' => 'Assignee', 'old' => 'Unassigned', 'new' => $viewer->name]]);
        $this->assertEvent($events['schedule_changed'], $administrator->name, [
            ['label' => 'Start date', 'old' => '2026-12-14', 'new' => '2026-12-16'],
            ['label' => 'Deadline type', 'old' => 'Date only', 'new' => 'Exact time'],
            ['label' => 'Date-only deadline', 'old' => '2026-12-20', 'new' => 'None'],
            ['label' => 'Timed deadline', 'old' => 'None', 'new' => '2026-12-22 21:30:00 UTC'],
            ['label' => 'Deadline timezone', 'old' => 'None', 'new' => 'UTC'],
        ]);
        $this->assertEvent($events['dependency_added'], $owner->name, [['label' => 'Prerequisite', 'old' => 'None', 'new' => 'Private prerequisite title']]);
        $this->assertEvent($events['dependency_removed'], $owner->name, [['label' => 'Prerequisite', 'old' => 'Private prerequisite title', 'new' => 'None']]);
        $this->assertEvent($events['visibility_added'], $administrator->name, [['label' => 'Client', 'old' => 'None', 'new' => $client->name]]);

        $html = $this->html($adminPage);
        $this->assertCount(5, $html->query('//*[@data-work-task-activity]//*[@data-work-activity-row]'));
        $schedule = '//*[@data-work-activity-action="schedule_changed"]';
        $this->assertCount(5, $html->query($schedule.'//*[@data-work-activity-detail]'));
        $this->assertCount(1, $html->query($schedule.'//time[@datetime="2026-12-15T14:35:27+00:00"]'));
        $this->assertStringContainsString('2026-12-15 14:35:27 UTC', $html->evaluate('normalize-space('.$schedule.'//time)'));
        $this->assertCount(1, $html->query($schedule.'//*[@data-work-activity-after and normalize-space(.)="2026-12-22 21:30:00 UTC"]'));
        $this->assertCount(1, $html->query($schedule.'//*[@data-work-activity-before and normalize-space(.)="2026-12-20"]'));
        $this->assertCount(1, $html->query('//*[@data-work-task-history]//*[@data-work-history-action="start"]'));
        $this->assertSame(['start'], $adminPage->viewData('transitions')->pluck('action')->all());

        $this->actingAsInPortal($viewer);
        $viewerPage = $this->get($staffDetail)->assertOk();
        $projected = $viewerPage->viewData('activities')->keyBy('action');
        $this->assertEvent($projected['dependency_added'], $owner->name, [['label' => 'Prerequisite', 'old' => 'None', 'new' => 'Restricted prerequisite']]);
        $this->assertEvent($projected['dependency_removed'], $owner->name, [['label' => 'Prerequisite', 'old' => 'Restricted prerequisite', 'new' => 'None']]);
        $this->assertEvent($projected['visibility_added'], $administrator->name, [['label' => 'Client', 'old' => 'None', 'new' => 'Client']]);
        $this->assertActivityHides($viewerPage, ['Private prerequisite title', $client->name, $prerequisite, $grant, 'Curated share title marker', 'Curated share summary marker']);

        $this->actingAsWithMfa($administrator);
        $this->deleteJson(route('admin.work.tasks.shares.destroy', [$task, $grant]), ['revision' => 7])->assertStatus(303);
        $after = $this->get($staffDetail)->assertOk();
        $afterEvents = $after->viewData('activities')->keyBy('action');
        $this->assertEvent($afterEvents['visibility_removed'], $administrator->name, [['label' => 'Client', 'old' => $client->name, 'new' => 'None']]);
        $this->assertEvent($afterEvents['visibility_added'], $administrator->name, [['label' => 'Client', 'old' => 'None', 'new' => $client->name]]);
        $this->assertActivityHides($after, [$prerequisite, $grant, 'Curated share title marker', 'Curated share summary marker']);
        $this->actingAsInPortal($viewer);
        $viewerAfter = $this->get($staffDetail)->assertOk();
        $this->assertEvent($viewerAfter->viewData('activities')->first(), $administrator->name, [
            ['label' => 'Client', 'old' => 'Client', 'new' => 'None'],
        ]);
        $this->assertActivityHides($viewerAfter, [$client->name, $prerequisite, $grant, 'Curated share title marker', 'Curated share summary marker']);
        $this->assertDatabaseCount('work_task_activity', 6);
        $this->assertDatabaseCount('work_task_transitions', 1);
    }

    public function test_legacy_activity_is_normalized_redacted_and_paginated_independently(): void
    {
        $actor = $this->account(User::ROLE_ADMIN, 'Active activity reader');
        $former = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended', 'name' => 'Private former staff name']);
        $outside = Workspace::query()->create(['slug' => 'activity-fixture-other', 'name' => 'Other activity workspace']);
        $foreign = $this->task($this->project($actor, 'Foreign task project', $outside->id), 'Foreign prerequisite text');
        $task = $this->task($this->project($actor, 'Legacy activity project'), 'Legacy activity task');
        $this->record($task, 2, $former, 'assignment_changed', ['assignee_user_id' => ['old' => $former->id, 'new' => null]]);
        $this->record($task, 3, $actor, 'schedule_changed', [
            'start_date' => ['old' => '2026-02-31', 'new' => '2026-12-16'],
            'due_at' => ['old' => 'raw-invalid-time-marker', 'new' => '2026-12-17 08:00:00'],
            'due_timezone' => ['old' => 'raw-zone-marker', 'new' => 'UTC'],
            'unknown_reference' => ['old' => 'unexpected-change-marker', 'new' => 'unexpected-change-marker'],
        ]);
        $this->record($task, 4, $actor, 'dependency_added', ['prerequisite_id' => ['old' => null, 'new' => $foreign]]);
        $this->record($task, 5, $actor, 'unexpected_action', ['unknown_reference' => ['old' => null, 'new' => 'unknown-action-marker']]);
        foreach (range(6, 19) as $revision) {
            $this->record($task, $revision, $actor, 'schedule_changed', ['start_date' => ['old' => null, 'new' => '2026-12-16']]);
        }
        DB::table('work_task_transitions')->insert([
            'task_id' => $task, 'revision' => 1, 'actor_user_id' => $actor->id, 'action' => 'start',
            'old_status' => 'todo', 'new_status' => 'in_progress', 'created_at' => '2026-12-15 14:35:27',
        ]);
        $this->actingAsWithMfa($actor);
        $first = $this->get(route('admin.work.tasks.show', $task))->assertOk();
        $pageOne = $first->viewData('activities');
        $this->assertSame(17, $pageOne->total());
        $this->assertSame([...range(19, 6), 4], $pageOne->pluck('revision')->all());
        $this->assertCount(1, $first->viewData('transitions'));
        $this->assertEquals([['label' => 'Prerequisite', 'old' => 'None', 'new' => 'Restricted prerequisite']], $pageOne->last()->details);
        $this->assertActivityHides($first, [$foreign, 'Foreign prerequisite text', 'unknown-action-marker']);

        $second = $this->get($pageOne->nextPageUrl())->assertOk();
        $this->assertSame([3, 2], $second->viewData('activities')->pluck('revision')->all());
        $events = $second->viewData('activities')->keyBy('action');
        $this->assertSame([
            ['label' => 'Start date', 'old' => 'Unavailable', 'new' => '2026-12-16'],
            ['label' => 'Timed deadline', 'old' => 'Unavailable', 'new' => '2026-12-17 08:00:00 UTC'],
            ['label' => 'Deadline timezone', 'old' => 'Unavailable', 'new' => 'UTC'],
        ], $events['schedule_changed']->details);
        $this->assertNull($events['assignment_changed']->actor_name);
        $this->assertSame([['label' => 'Assignee', 'old' => 'Former staff member', 'new' => 'Unassigned']], $events['assignment_changed']->details);
        $this->assertStringContainsString('Former staff member', $this->html($second)->evaluate('normalize-space(//*[@data-work-activity-action="assignment_changed"])'));
        $this->assertCount(1, $second->viewData('transitions'));
        $this->assertActivityHides($second, ['Private former staff name', 'raw-invalid-time-marker', 'raw-zone-marker', 'unexpected-change-marker', '2026-02-31']);
        $this->assertDatabaseCount('work_task_activity', 18);
        $this->assertDatabaseCount('work_task_transitions', 1);
    }

    private function account(string $role, string $name): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'name' => $name]);
    }

    private function project(User $owner, string $title, ?int $workspace = null): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => $workspace ?? Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => $title, 'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function task(string $project, string $title): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert([
            'id' => $id, 'project_id' => $project, 'title' => $title, 'status' => 'todo', 'start_date' => '2026-12-14',
            'deadline_kind' => 'date', 'due_on' => '2026-12-20', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function record(string $task, int $revision, User $actor, string $action, array $changes): void
    {
        DB::table('work_task_activity')->insert([
            'task_id' => $task, 'revision' => $revision, 'actor_user_id' => $actor->id, 'action' => $action,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => '2026-12-15 14:35:27',
        ]);
    }

    private function assertEvent(object $event, string $actor, array $details): void
    {
        $this->assertSame($actor, $event->actor_name);
        $this->assertSame('2026-12-15 14:35:27', $event->created_at);
        $this->assertSame($details, $event->details);
        $this->assertSame(['id', 'revision', 'action', 'created_at', 'actor_name', 'details'], array_keys((array) $event));
    }

    private function assertActivityHides(TestResponse $page, array $markers): void
    {
        $xpath = $this->html($page);
        $section = $xpath->query('//*[@data-work-task-activity]');
        $this->assertCount(1, $section);
        $node = $section->item(0);
        $rendered = $node->ownerDocument->saveHTML($node);
        $projected = json_encode($page->viewData('activities')->items(), JSON_THROW_ON_ERROR);
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $rendered);
            $this->assertStringNotContainsString($marker, $projected);
        }
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
