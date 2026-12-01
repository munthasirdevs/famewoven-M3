<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffAndRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_access_preview_does_not_mutate_and_prevents_role_escalation(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        // Staff directory & filters render cleanly in dark UI
        $this->actingAsWithMfa($owner)
            ->get(route('admin.staff.index', ['role' => User::ROLE_EDITOR, 'state' => 'active']))
            ->assertOk()
            ->assertSee($editor->email);

        // Access review delta preview NEVER alters DB roles
        $this->actingAsWithMfa($owner)
            ->get(route('admin.staff.access-review', $editor))
            ->assertOk()
            ->assertSee('Delta if granted');
        $this->assertSame(User::ROLE_EDITOR, $editor->fresh()->staffRole());

        // Editor cannot invite anyone or view staff directory
        $this->actingAsWithMfa($editor)
            ->get(route('admin.staff.index'))
            ->assertForbidden();
        $this->actingAsWithMfa($editor)
            ->post(route('admin.staff.store-invite'), ['name' => 'Bad', 'email' => 'bad@example.test', 'role' => User::ROLE_VIEWER])
            ->assertForbidden();

        // Admin cannot escalate self or promote anyone to Super Admin
        $this->actingAsWithMfa($admin)
            ->post(route('admin.staff.apply-role-changes', $editor), [
                'roles' => [User::ROLE_SUPER_ADMIN],
                'reason' => 'Privilege escalation attempt',
            ])
            ->assertForbidden();
        $this->actingAsWithMfa($admin)
            ->post(route('admin.staff.apply-role-changes', $admin), [
                'roles' => [User::ROLE_SUPER_ADMIN],
                'reason' => 'Self escalation attempt',
            ])
            ->assertForbidden();
        $this->assertSame(User::ROLE_EDITOR, $editor->fresh()->staffRole());
    }

    public function test_overlapping_roles_effective_permissions_match_actual_gates_and_prevent_record_id_guessing(): void
    {
        $hybridStaff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $hybridStaff->grantWorkspaceRole(User::ROLE_VIEWER);

        $effective = $hybridStaff->effectivePermissions();
        $this->assertTrue($effective['view-work'] ?? false);
        $this->assertArrayNotHasKey('access-finance', $effective);
        $this->assertArrayNotHasKey('access-god-settings', $effective);

        $this->assertFalse(Gate::forUser($hybridStaff)->allows('view-staff-invoices'));
        $this->assertFalse(Gate::forUser($hybridStaff)->allows('manage-god-settings'));

        // Cross-scope ID-guessing check on private project & invoice
        $otherAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $wsId = Workspace::defaultId();
        $privateProjectId = (string) Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $privateProjectId,
            'workspace_id' => $wsId,
            'owner_user_id' => $otherAdmin->id,
            'created_by' => $otherAdmin->id,
            'title' => 'Executive Confidential Project',
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'priv-proj'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsWithMfa($hybridStaff)
            ->get(route('admin.work.projects.show', $privateProjectId))
            ->assertNotFound();
    }

    public function test_temporary_access_expiry_takes_effect_without_silent_renewal(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $user = User::factory()->create(['role' => 'client', 'status' => 'active']);

        // Grant temporary editor access for 2 hours
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.temporary-access', $user), [
                'role' => User::ROLE_EDITOR,
                'expires_hours' => 2,
                'reason' => 'Short audit window',
            ])
            ->assertRedirect();

        $user = $user->fresh();
        $this->assertTrue($user->hasRole(User::ROLE_EDITOR));

        // User accesses Work workspace while temporary grant is active
        $this->actingAsWithMfa($user)
            ->get(route('admin.work.index'))
            ->assertOk();

        // Travel past expiry -> scheduled command revokes without silent renewal
        $this->travel(3)->hours();
        $this->artisan('access:check-expired')->assertExitCode(0);

        $this->assertFalse($user->fresh()->hasRole(User::ROLE_EDITOR));
        $this->assertDatabaseHas('activity_logs', ['event' => 'staff.temporary_access.expired']);

        // Signed-in session loses access immediately on next request
        $this->get(route('admin.work.index'))->assertRedirect(route('admin.login'));
    }

    public function test_revocation_invalidates_signed_in_staff_session_on_next_request(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        // Staff starts an open Work session
        $this->actingAsWithMfa($staff);
        $this->app['auth']->guard('web')->login($staff);
        session()->save();
        $staffCookie = session()->getId();

        $this->withCredentials()->withCookie(config('session.cookie'), $staffCookie)
            ->get(route('admin.work.index'))
            ->assertOk();

        // Owner revokes staff access in a fresh request context
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.revoke', $staff), ['reason' => 'Offboarded'])
            ->assertRedirect();

        // Staff's previously open session immediately fails on next protected request
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($staffCookie);

        $this->withCredentials()->withCookie(config('session.cookie'), $staffCookie)
            ->getJson(route('admin.work.index'))
            ->assertUnauthorized();
    }

    public function test_safe_suspension_reassigns_active_work_preserves_financial_history_and_protects_last_owner(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $departing = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $wsId = Workspace::defaultId();

        // Last owner cannot be suspended, revoked, or demoted
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.suspend', $owner), ['reason' => 'Cannot lock out platform'])
            ->assertStatus(409);
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.revoke', $owner), ['reason' => 'Cannot lock out platform'])
            ->assertStatus(409);
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.apply-role-changes', $owner), ['roles' => [User::ROLE_VIEWER], 'reason' => 'Cannot demote sole owner'])
            ->assertStatus(409);

        // Seed active project + active task + completed task + invoice history under departing user
        $projId = (string) Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $projId, 'workspace_id' => $wsId, 'owner_user_id' => $departing->id, 'created_by' => $departing->id,
            'title' => 'Active Handover Project', 'submission_id' => (string) Str::uuid(), 'request_hash' => hash('sha256', 'p1'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $openTask = (string) Str::uuid();
        DB::table('work_tasks')->insert([
            'id' => $openTask, 'project_id' => $projId, 'created_by' => $departing->id, 'assignee_user_id' => $departing->id,
            'title' => 'Open Handover Task', 'status' => 'in_progress', 'deadline_kind' => 'none',
            'submission_id' => (string) Str::uuid(), 'request_hash' => hash('sha256', 't1'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $doneTask = (string) Str::uuid();
        DB::table('work_tasks')->insert([
            'id' => $doneTask, 'project_id' => $projId, 'created_by' => $departing->id, 'assignee_user_id' => $departing->id,
            'title' => 'Historical Done Task', 'status' => 'done', 'deadline_kind' => 'none',
            'submission_id' => (string) Str::uuid(), 'request_hash' => hash('sha256', 't2'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'workspace_id' => $wsId, 'user_id' => $departing->id, 'invoice_number' => 'INV-HIST-001', 'status' => 'paid',
            'issue_date' => '2026-11-01', 'due_date' => '2026-11-15', 'client_name' => 'Audit Client', 'currency' => 'USD',
            'subtotal' => 100.00, 'total' => 100.00, 'paid_amount' => 100.00, 'balance_due' => 0.00,
            'issued_at' => now(), 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Suspend departing user cleanly
        $this->actingAsWithMfa($owner)
            ->post(route('admin.staff.suspend', $departing), ['reason' => 'Role departure handover'])
            ->assertRedirect();

        $this->assertSame('suspended', $departing->fresh()->status);
        // Active work transferred to successor ($owner), while done task & financial invoice preserved
        $this->assertSame($owner->id, DB::table('work_projects')->where('id', $projId)->value('owner_user_id'));
        $this->assertSame($owner->id, DB::table('work_tasks')->where('id', $openTask)->value('assignee_user_id'));
        $this->assertSame($departing->id, DB::table('work_tasks')->where('id', $doneTask)->value('assignee_user_id'));
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'user_id' => $departing->id]);

        // Quarterly review command executes cleanly
        $this->artisan('access:review-schedule')->assertExitCode(0);
        $this->assertTrue(ActivityLog::query()->where('event', 'access_review_scheduled')->exists());
    }
}
