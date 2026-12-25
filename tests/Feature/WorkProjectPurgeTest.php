<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkProjectPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_permanent_project_deletion_enforces_retention_policy_and_role_permissions(): void
    {
        $now = CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC');
        $this->travelTo($now);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $wsId = Workspace::defaultId();

        $projectId = (string) Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $projectId,
            'workspace_id' => $wsId,
            'owner_user_id' => $editor->id,
            'created_by' => $admin->id,
            'title' => 'Completed Retention Project',
            'revision' => 2,
            'archived_at' => $now->subDays(45)->toDateTimeString(),
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'proj-retention'),
            'created_at' => $now->subDays(60),
            'updated_at' => $now->subDays(45),
        ]);

        $taskId = (string) Str::uuid();
        DB::table('work_tasks')->insert([
            'id' => $taskId,
            'project_id' => $projectId,
            'created_by' => $admin->id,
            'assignee_user_id' => $editor->id,
            'title' => 'Archived completed task',
            'status' => 'done',
            'deadline_kind' => 'none',
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'task-retention'),
            'created_at' => $now->subDays(60),
            'updated_at' => $now->subDays(45),
        ]);

        // Editor cannot purge even an owned archived project
        $this->actingAsWithMfa($editor)
            ->deleteJson(route('admin.work.projects.purge', $projectId), [
                'revision' => 2,
                'reason' => 'Editor purge attempt',
            ])
            ->assertForbidden();

        // Default retention = 365 days -> archived 45 days ago is rejected (409)
        $this->actingAsWithMfa($admin)
            ->deleteJson(route('admin.work.projects.purge', $projectId), [
                'revision' => 2,
                'reason' => 'Premature delete check',
            ])
            ->assertStatus(409);
        $this->assertDatabaseHas('work_projects', ['id' => $projectId]);

        // Set workspace retention window to 30 days (approved via settings) -> 45 days archived is now eligible!
        DB::table('workspace_settings')->insert([
            'workspace_id' => $wsId,
            'setting_key' => 'privacy_retention_work_archived_tasks_days',
            'value' => '30',
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsWithMfa($admin)
            ->deleteJson(route('admin.work.projects.purge', $projectId), [
                'revision' => 2,
                'reason' => 'Expired past 30-day retention window',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'purged');

        $this->assertDatabaseMissing('work_projects', ['id' => $projectId]);
        $this->assertDatabaseMissing('work_tasks', ['id' => $taskId]);
        $this->assertTrue(ActivityLog::query()->where('event', 'work.project.purged')->exists());
    }
}
