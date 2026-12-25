<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkTaskNoticesTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_uses_revisioned_native_forms_and_only_the_current_assignee_gets_a_notice(): void
    {
        Mail::fake();
        Notification::fake();
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR);
        $before = $this->staff(User::ROLE_VIEWER);
        $after = $this->staff(User::ROLE_VIEWER);
        $task = $this->task($this->project($owner), 'Private assigned deliverable');
        $taskUrl = route('admin.work.tasks.show', $task);
        $assignmentUrl = route('admin.work.tasks.assignment', $task);
        $this->actingAsWithMfa($owner);
        $form = $this->html($this->get($taskUrl)->assertOk());
        $scope = '//form[@data-work-assignment-form and @action="'.$assignmentUrl.'" and @method="POST"]';
        $this->assertCount(1, $form->query($scope));
        $this->assertCount(1, $form->query($scope.'//*[@name="assignee_id"]'));
        $this->assertSame('PATCH', $form->evaluate('string('.$scope.'//input[@name="_method"]/@value)'));
        $revision = $form->evaluate('string('.$scope.'//input[@name="revision"]/@value)');
        $token = $form->evaluate('string('.$scope.'//input[@name="_token"]/@value)');
        $this->assertSame('1', $revision);
        $this->assertNotEmpty($token);

        $fields = ['_method' => 'PATCH', 'revision' => $revision, 'assignee_id' => $before->id];
        $this->post($assignmentUrl, $fields)->assertStatus(419);
        $this->post($assignmentUrl, $fields + ['_token' => $token])->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_task_notices', [
            'task_id' => $task, 'recipient_user_id' => $before->id, 'kind' => 'assignment', 'status' => 'pending', 'attempts' => 0,
        ]);
        $this->assign($task, $before->id, 2)->assertStatus(303);
        $this->assign($task, $after->id, 1)->assertStatus(409);
        $this->assertDatabaseCount('work_task_notices', 1);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'assignee_user_id' => $before->id, 'revision' => 2]);
        $this->assign($task, $after->id, 2)->assertStatus(303)->assertRedirect($taskUrl);
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertDatabaseHas('work_task_notices', ['task_id' => $task, 'recipient_user_id' => $before->id, 'kind' => 'assignment', 'status' => 'suppressed', 'attempts' => 0]);
        $this->assertDatabaseHas('work_task_notices', ['task_id' => $task, 'recipient_user_id' => $after->id, 'kind' => 'assignment', 'status' => 'delivered', 'attempts' => 1]);
        $this->assertDatabaseCount('work_task_notices', 2);

        $this->actingAsInPortal($before);
        $this->inbox()->assertOk()->assertDontSee('Private assigned deliverable')->assertDontSee($taskUrl);
        $this->actingAsInPortal($after);
        $inbox = $this->inbox()->assertOk()->assertSeeText('Private assigned deliverable')->assertSee($taskUrl)
            ->assertSee('data-work-notices', false)->assertSee('data-work-notice-status', false);
        $this->assertTrue($inbox->headers->hasCacheControlDirective('no-store'));
        $this->assertCount(1, $inbox->viewData('notices'));
        $this->assign($task, $before->id, 3)->assertForbidden();

        $this->actingAsWithMfa($owner);
        $ownerInbox = $this->get(route('admin.work.notifications.index', ['recipient_user_id' => $after->id]))->assertOk();
        $this->assertCount(0, $ownerInbox->viewData('notices'));
        $this->assign($task, null, 3)->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'assignee_user_id' => null, 'revision' => 4]);
        $this->assertDatabaseCount('work_task_notices', 2);
        $rows = DB::table('work_task_activity')->where('task_id', $task)->where('action', 'assignment_changed')->orderBy('revision')->get();
        $this->assertSame([
            [2, $owner->id, ['assignee_user_id' => ['old' => null, 'new' => $before->id]]],
            [3, $owner->id, ['assignee_user_id' => ['old' => $before->id, 'new' => $after->id]]],
            [4, $owner->id, ['assignee_user_id' => ['old' => $after->id, 'new' => null]]],
        ], $rows->map(static fn ($row): array => [
            (int) $row->revision, (int) $row->actor_user_id, json_decode($row->changes, true, flags: JSON_THROW_ON_ERROR),
        ])->all());
        $this->actingAsInPortal($after);
        $this->inbox()->assertOk()->assertDontSee('Private assigned deliverable')->assertDontSee($taskUrl);
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_an_initial_assignment_creates_one_notice_and_finishing_the_task_suppresses_it(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $recipient = $this->staff(User::ROLE_VIEWER);
        $project = $this->project($owner);
        $this->actingAsWithMfa($owner);
        $store = route('admin.work.tasks.store', $project);
        $input = [
            'submission_id' => Str::uuid()->toString(), 'title' => 'Initially assigned task', 'status' => 'in_progress',
            'assignee_id' => $recipient->id, 'deadline_kind' => 'none',
        ];
        $first = $this->post($store, $input)->assertStatus(303);
        $location = $first->headers->get('Location');
        $id = basename(parse_url($location, PHP_URL_PATH));
        $this->post($store, $input)->assertStatus(303)->assertRedirect($location);
        $this->assertDatabaseCount('work_tasks', 1);
        $this->assertDatabaseCount('work_task_notices', 1);
        $this->assertDatabaseHas('work_task_notices', ['task_id' => $id, 'recipient_user_id' => $recipient->id, 'kind' => 'assignment', 'status' => 'pending']);
        $this->patchJson(route('admin.work.tasks.transition', $id), ['action' => 'complete', 'revision' => 1])->assertStatus(303);
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertDatabaseHas('work_task_notices', ['task_id' => $id, 'recipient_user_id' => $recipient->id, 'status' => 'suppressed', 'attempts' => 0]);
        $this->assertDatabaseCount('work_task_notices', 1);
    }

    public function test_utc_reminders_are_scoped_to_live_upcoming_tasks_and_deduplicate_across_scheduler_runs(): void
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Dhaka');
        $this->beforeApplicationDestroyed(static fn () => date_default_timezone_set($timezone));
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:59:45', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR);
        $recipient = $this->staff(User::ROLE_VIEWER);
        $suspended = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended']);
        $project = $this->project($owner);
        $assigned = ['assignee_user_id' => $recipient->id];
        $calendar = ['deadline_kind' => 'date', 'due_on' => '2026-12-15'];
        $timed = ['deadline_kind' => 'time', 'due_timezone' => 'UTC'];
        $today = $this->task($project, 'Due today in UTC', $assigned + $calendar);
        $now = $this->task($project, 'Due right now', $assigned + $timed + ['due_at' => '2026-12-15 23:59:45']);
        $horizon = $this->task($project, 'Due in exactly 24 hours', $assigned + $timed + ['due_at' => '2026-12-16 23:59:45']);
        $this->task($project, 'Due on tomorrow UTC', $assigned + ['deadline_kind' => 'date', 'due_on' => '2026-12-16']);
        $this->task($project, 'Elapsed scheduled moment', $assigned + $timed + ['due_at' => '2026-12-15 23:59:44']);
        $this->task($project, 'Beyond horizon', $assigned + $timed + ['due_at' => '2026-12-16 23:59:46']);
        $this->task($project, 'Previous day', $assigned + ['deadline_kind' => 'date', 'due_on' => '2026-12-14']);
        $this->task($project, 'Done task', $assigned + $calendar + ['status' => 'done']);
        $this->task($project, 'Cancelled task', $assigned + $calendar + ['status' => 'cancelled']);
        $this->task($project, 'Unknown assignee', $calendar);
        $inactive = $this->task($project, 'Inactive assignee', $calendar + ['assignee_user_id' => $suspended->id]);

        $this->artisan('work:deliver-notices')->assertSuccessful();
        $first = DB::table('work_task_notices')->orderBy('task_id')->get();
        $delivered = $first->where('status', 'delivered');
        $this->assertEqualsCanonicalizing([$today, $now, $horizon], $delivered->pluck('task_id')->all());
        foreach ($delivered as $notice) {
            $this->assertSame($recipient->id, (int) $notice->recipient_user_id);
            $this->assertSame('due_reminder', $notice->kind);
            $this->assertSame(1, (int) $notice->attempts);
        }
        $this->assertCount(4, $first);
        $this->assertDatabaseHas('work_task_notices', [
            'task_id' => $inactive, 'recipient_user_id' => $suspended->id, 'kind' => 'due_reminder', 'status' => 'suppressed', 'attempts' => 0,
        ]);
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertEquals($first->all(), DB::table('work_task_notices')->orderBy('task_id')->get()->all());
        $this->actingAsInPortal($recipient);
        $inbox = $this->inbox()->assertOk()->assertSeeText('Due today in UTC')->assertSeeText('Due in exactly 24 hours')
            ->assertDontSee('Due on tomorrow UTC')->assertDontSee('Done task');
        $this->assertCount(3, $inbox->viewData('notices'));
    }

    public function test_personal_assignment_and_reminder_preferences_are_independent_and_checked_at_delivery(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 14:00:00', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR);
        $remindersOnly = $this->staff(User::ROLE_VIEWER);
        $assignmentsOnly = $this->staff(User::ROLE_VIEWER);
        $project = $this->project($owner);
        $calendar = ['deadline_kind' => 'date', 'due_on' => '2026-12-15'];
        $first = $this->task($project, 'Reminder recipient task', $calendar);
        $second = $this->task($project, 'Assignment recipient task', $calendar);
        $this->actingAsWithMfa($owner);
        $this->assign($first, $remindersOnly->id, 1)->assertStatus(303);
        $this->assign($second, $assignmentsOnly->id, 1)->assertStatus(303);
        $this->assertDatabaseCount('work_task_notices', 2);

        $preferences = route('admin.work.notifications.preferences');
        $this->actingAsInPortal($remindersOnly);
        $inbox = $this->inbox()->assertOk();
        $default = $inbox->viewData('noticePreferences');
        $this->assertTrue((bool) data_get($default, 'assignment_enabled'));
        $this->assertTrue((bool) data_get($default, 'reminder_enabled'));
        $form = $this->html($inbox);
        $scope = '//form[@data-work-notice-preferences and @action="'.$preferences.'" and @method="POST"]';
        $this->assertCount(1, $form->query($scope));
        $this->assertSame('PATCH', $form->evaluate('string('.$scope.'//input[@name="_method"]/@value)'));
        foreach (['assignment_enabled', 'reminder_enabled'] as $field) {
            $this->assertCount(1, $form->query($scope.'//input[@name="'.$field.'" and @type="hidden" and @value="0"]'));
            $this->assertCount(1, $form->query($scope.'//input[@name="'.$field.'" and @type="checkbox" and @value="1"]'));
        }
        $this->patch($preferences, ['assignment_enabled' => '0', 'reminder_enabled' => '1'])->assertStatus(303);
        $this->actingAsInPortal($assignmentsOnly);
        $unaffected = $this->inbox()->assertOk()->viewData('noticePreferences');
        $this->assertTrue((bool) data_get($unaffected, 'assignment_enabled'));
        $this->assertTrue((bool) data_get($unaffected, 'reminder_enabled'));
        $this->patch($preferences, ['assignment_enabled' => '1', 'reminder_enabled' => '0'])->assertStatus(303);
        $this->assertDatabaseHas('work_task_notice_preferences', [
            'workspace_id' => Workspace::defaultId(), 'user_id' => $remindersOnly->id, 'assignment_enabled' => false, 'reminder_enabled' => true,
        ]);
        $this->assertDatabaseHas('work_task_notice_preferences', [
            'workspace_id' => Workspace::defaultId(), 'user_id' => $assignmentsOnly->id, 'assignment_enabled' => true, 'reminder_enabled' => false,
        ]);
        $this->artisan('work:deliver-notices')->assertSuccessful();
        foreach ([
            [$first, $remindersOnly->id, 'assignment', 'suppressed', 0], [$first, $remindersOnly->id, 'due_reminder', 'delivered', 1],
            [$second, $assignmentsOnly->id, 'assignment', 'delivered', 1], [$second, $assignmentsOnly->id, 'due_reminder', 'suppressed', 0],
        ] as [$task, $recipient, $kind, $status, $attempts]) {
            $this->assertDatabaseHas('work_task_notices', [
                'task_id' => $task, 'recipient_user_id' => $recipient, 'kind' => $kind, 'status' => $status, 'attempts' => $attempts,
            ]);
        }
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertDatabaseCount('work_task_notices', 4);
    }

    public function test_failed_delivery_is_recorded_and_a_later_attempt_clears_the_failure(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $recipient = $this->staff(User::ROLE_VIEWER);
        $task = $this->task($this->project($owner), 'Retryable in-app notice');
        $this->actingAsWithMfa($owner);
        $this->assign($task, $recipient->id, 1)->assertStatus(303);
        DB::unprepared("CREATE TRIGGER fail_fixture_notice_delivery BEFORE UPDATE OF status ON work_task_notices WHEN NEW.status = 'delivered' BEGIN SELECT RAISE(ABORT, 'synthetic-private-trigger-detail'); END");
        try {
            $this->artisan('work:deliver-notices')->assertExitCode(1);
        } finally {
            DB::unprepared('DROP TRIGGER fail_fixture_notice_delivery');
        }
        $this->assertDatabaseHas('work_task_notices', [
            'task_id' => $task, 'recipient_user_id' => $recipient->id, 'kind' => 'assignment', 'status' => 'failed', 'attempts' => 1,
            'failure_reason' => 'In-app delivery failed.',
        ]);
        $this->actingAsInPortal($recipient);
        $this->inbox()->assertOk()->assertSeeText('In-app delivery failed.')->assertDontSee('synthetic-private-trigger-detail');
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertDatabaseHas('work_task_notices', [
            'task_id' => $task, 'recipient_user_id' => $recipient->id, 'status' => 'delivered', 'attempts' => 2, 'failure_reason' => null,
        ]);
        $this->assertDatabaseCount('work_task_notices', 1);
        $this->inbox()->assertOk()->assertSeeText('Retryable in-app notice')->assertDontSee('In-app delivery failed.');
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(User $owner): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => Workspace::defaultId(), 'owner_user_id' => $owner->id,
            'created_by' => $owner->id, 'title' => 'Task notice test project', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function task(string $project, string $title, array $values = []): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert(array_replace([
            'id' => $id, 'project_id' => $project, 'created_by' => DB::table('work_projects')->where('id', $project)->value('created_by'),
            'title' => $title, 'status' => 'todo', 'deadline_kind' => 'none', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ], $values));

        return $id;
    }

    private function assign(string $task, ?int $assignee, int $revision): TestResponse
    {
        return $this->patchJson(route('admin.work.tasks.assignment', $task), ['assignee_id' => $assignee, 'revision' => $revision], [
            'X-CSRF-TOKEN' => session()->token(),
        ]);
    }

    private function inbox(): TestResponse
    {
        return $this->get(route('admin.work.notifications.index'));
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
