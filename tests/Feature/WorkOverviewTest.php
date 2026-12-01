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

class WorkOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_counts_top_level_deliverables_and_separate_active_workload_at_utc_boundaries(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:59:00', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR, 'Producing editor');
        $assignee = $this->staff(User::ROLE_VIEWER, 'Production assignee');
        $former = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended', 'name' => 'Former team member personal name']);
        $project = $this->project($owner, 'December production');
        $oldDate = ['deadline_kind' => 'date', 'due_on' => '2026-12-14'];
        $finished = $this->task($project, 'Delivered task', ['status' => 'done', 'assignee_user_id' => $assignee->id] + $oldDate);
        $this->task($project, 'Cancelled task', ['status' => 'cancelled', 'assignee_user_id' => $assignee->id] + $oldDate);
        $doublyBlocked = $this->task($project, 'Manually blocked with a prerequisite', [
            'status' => 'blocked', 'assignee_user_id' => $assignee->id, 'deadline_kind' => 'date', 'due_on' => '2026-12-15',
        ]);
        $waiting = $this->task($project, 'Waiting for unfinished work', $this->deadline('2026-12-15 00:00:00'));
        $child = $this->task($project, 'Required subtask', ['assignee_user_id' => $assignee->id] + $oldDate);
        $exact = $this->task($project, 'Exact deadline', $this->deadline('2026-12-15 00:01:00'));
        $manualOnly = $this->task($project, 'Manual block without prerequisites', [
            'status' => 'blocked', 'assignee_user_id' => $former->id,
        ] + $this->deadline('2026-12-14 23:58:00'));
        DB::table('work_task_subtasks')->insert(['parent_task_id' => $waiting, 'child_task_id' => $child, 'is_required' => true]);
        $this->prerequisite($doublyBlocked, $child);
        $this->prerequisite($waiting, $child);
        $this->prerequisite($exact, $finished);

        $this->actingAsWithMfa($owner);
        $assignments = ['Unassigned' => 2, $assignee->name => 2, 'Former staff member' => 1];
        $this->assertOverview($this->overview(), 1, 5, 1, 3, $assignments);
        $this->assertOverdueTasks([$manualOnly]);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 00:01:00', 'UTC'));
        $page = $this->overview();
        $this->assertOverview($page, 1, 5, 3, 3, $assignments);
        $this->assertOverdueTasks([$manualOnly, $waiting, $child]);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 00:01:01', 'UTC'));
        $this->assertOverview($this->overview(), 1, 5, 4, 3, $assignments);
        $this->assertOverdueTasks([$manualOnly, $waiting, $child, $exact]);

        $this->patch(route('admin.work.tasks.transition', $child), ['action' => 'complete', 'revision' => 1])->assertStatus(303);
        $this->assertOverview($this->overview(), 1, 5, 3, 2, ['Unassigned' => 2, $assignee->name => 1, 'Former staff member' => 1]);
        $this->patch(route('admin.work.tasks.transition', $waiting), ['action' => 'complete', 'revision' => 1])->assertStatus(303);
        $this->assertOverview($this->overview(), 2, 5, 2, 2, ['Unassigned' => 1, $assignee->name => 1, 'Former staff member' => 1]);

        $page->assertSee('Progress counts visible top-level tasks, excluding cancelled tasks.')
            ->assertSee('The workload includes visible active tasks and subtasks.')
            ->assertDontSee($former->name);
        $xpath = $this->html($page);
        $overview = '//*[@data-work-overview]';
        $this->assertSame('1 of 5 deliverables complete', $xpath->evaluate('normalize-space('.$overview.'//*[@data-work-deliverable-progress])'));
        $this->assertSame('3', $xpath->evaluate('normalize-space('.$overview.'//*[@data-work-overdue-total])'));
        $this->assertSame('3', $xpath->evaluate('normalize-space('.$overview.'//*[@data-work-blocked-total])'));
        $this->assertCount(3, $xpath->query($overview.'//*[@data-work-assignment-workload]/li'));
    }

    public function test_overview_obeys_work_scope_for_assigned_and_reviewing_staff(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));
        $admin = $this->staff(User::ROLE_ADMIN, 'Workspace administrator');
        $owner = $this->staff(User::ROLE_EDITOR, 'Production lead');
        $otherOwner = $this->staff(User::ROLE_EDITOR, 'Review project lead');
        $viewer = $this->staff(User::ROLE_VIEWER, 'Assigned viewer');
        $hiddenAssignee = $this->staff(User::ROLE_VIEWER, 'Private assignee');
        $unrelated = $this->staff(User::ROLE_VIEWER, 'Unrelated auditor');
        $owned = $this->project($owner, 'Production scope');
        $reviewProject = $this->project($otherOwner, 'Review scope');
        $foreignWorkspace = Workspace::query()->create(['slug' => 'work-overview-other', 'name' => 'Another workspace']);
        $foreign = $this->project($owner, 'Foreign project title', $foreignWorkspace->id);
        $oldDate = ['deadline_kind' => 'date', 'due_on' => '2026-12-14'];
        $assigned = $this->task($owned, 'Viewer assignment', ['assignee_user_id' => $viewer->id] + $oldDate);
        $this->task($owned, 'Private managed task', ['status' => 'blocked', 'assignee_user_id' => $hiddenAssignee->id]);
        $this->task($owned, 'Managed delivery', ['status' => 'done']);
        $review = $this->task($reviewProject, 'Viewer review', [
            'status' => 'in_review', 'assignee_user_id' => $otherOwner->id, 'review_required' => true, 'reviewer_user_id' => $viewer->id,
        ]);
        $prerequisite = $this->task($reviewProject, 'Hidden prerequisite title', $oldDate);
        $outside = $this->task($foreign, 'Foreign task title', ['status' => 'blocked', 'assignee_user_id' => $viewer->id] + $oldDate);
        $this->prerequisite($review, $prerequisite);
        $this->prerequisite($assigned, $outside);

        $cases = [
            [$viewer, ['Production scope', 'Review scope'], 0, 2, 1, 1, [$viewer->name => 1, $otherOwner->name => 1]],
            [$owner, ['Production scope'], 1, 3, 1, 1, [$viewer->name => 1, $hiddenAssignee->name => 1]],
            [$admin, ['Production scope', 'Review scope'], 1, 5, 2, 2, [$viewer->name => 1, $hiddenAssignee->name => 1, $otherOwner->name => 1, 'Unassigned' => 1]],
            [$unrelated, [], 0, 0, 0, 0, []],
        ];
        foreach ($cases as [$actor, $projectTitles, $done, $total, $overdue, $blocked, $assignments]) {
            if ($actor->staffRole() === User::ROLE_VIEWER) {
                $this->actingAsInPortal($actor);
            } else {
                $this->actingAsWithMfa($actor);
            }
            $page = $this->overview();
            $this->assertOverview($page, $done, $total, $overdue, $blocked, $assignments);
            $this->assertEqualsCanonicalizing($projectTitles, $page->viewData('projects')->pluck('title')->all());
            $page->assertDontSee('Foreign project title')->assertDontSee('Foreign task title')->assertDontSee('Hidden prerequisite title');
        }
        $page->assertSee('No visible deliverables.')->assertSee('No active tasks to show.')->assertDontSee($hiddenAssignee->name);
    }

    private function overview(): TestResponse
    {
        $page = $this->get(route('admin.work.index'))->assertOk();
        $this->assertTrue($page->headers->hasCacheControlDirective('private'));
        $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));

        return $page;
    }

    private function assertOverview(TestResponse $page, int $done, int $total, int $overdue, int $blocked, array $assignments): void
    {
        $overview = $page->viewData('workOverview');
        $this->assertSame(['done' => $done, 'total' => $total], $overview['progress']);
        $this->assertSame($overdue, $overview['overdue']);
        $this->assertSame($blocked, $overview['blocked']);
        $this->assertSame('workload_page', $overview['assignments']->getPageName());
        $this->assertCount(count($assignments), $overview['assignments']);
        $this->assertEquals($assignments, $overview['assignments']->pluck('active_tasks', 'assignee_name')->all());
        foreach ($overview['assignments'] as $entry) {
            $this->assertEqualsCanonicalizing(['assignee_name', 'active_tasks'], array_keys(get_object_vars($entry)));
        }
    }

    private function assertOverdueTasks(array $expected): void
    {
        $page = $this->get(route('admin.work.tasks.index', ['overdue' => '1']))->assertOk();
        $this->assertEqualsCanonicalizing($expected, $page->viewData('tasks')->pluck('id')->all());
    }

    private function staff(string $role, string $name): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'name' => $name]);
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

    private function task(string $project, string $title, array $fields = []): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert($fields + [
            'id' => $id, 'project_id' => $project, 'title' => $title, 'status' => 'in_progress', 'deadline_kind' => 'none',
            'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function deadline(string $when): array
    {
        return ['deadline_kind' => 'time', 'due_at' => $when, 'due_timezone' => 'UTC'];
    }

    private function prerequisite(string $task, string $prerequisite): void
    {
        DB::table('work_task_dependencies')->insert(['task_id' => $task, 'prerequisite_task_id' => $prerequisite]);
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
