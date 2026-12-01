<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkTaskRecurrences;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

class WorkTaskRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_schedule_and_replayed_worker_create_only_one_occurrence_and_assignment_notice(): void
    {
        $due = CarbonImmutable::parse('2026-12-16 03:30:00', 'UTC');
        $this->travelTo($due->subSecond());
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->account(User::ROLE_EDITOR);
        $assignee = $this->account(User::ROLE_VIEWER);
        $reviewer = $this->account(User::ROLE_VIEWER);
        $project = $this->project($owner);
        $this->actingAsWithMfa($owner);
        $created = $this->post(route('admin.work.tasks.store', $project), [
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => 'Nightly production check',
            'description' => 'Review the delivered work.', 'assignee_id' => $assignee->id, 'reviewer_id' => $reviewer->id,
            'status' => 'todo', 'priority' => 'high', 'deadline_kind' => 'date', 'due_date' => '2026-12-20',
        ])->assertStatus(303);
        $task = Str::afterLast($created->headers->get('Location'), '/');
        $templateBefore = DB::table('work_tasks')->where('id', $task)->first();
        $detail = route('admin.work.tasks.show', $task);
        $store = route('admin.work.tasks.recurrence.store', $task);
        $stop = route('admin.work.tasks.recurrence.stop', $task);
        $settings = ['frequency' => 'daily', 'timezone' => 'America/New_York', 'next_local_date' => '2026-12-15', 'local_time' => '22:30'];
        $page = $this->get($detail)->assertOk();
        $form = $this->nativeForm($page, 'data-work-recurrence-form', $store);
        $this->assertSame('0', $form['rule_revision']);
        $this->assertCount(1, $this->html($page)->query('//*[@data-work-recurrence-form]//select[@name="timezone"]/option[@value="America/New_York"]'));
        $this->post($store, $settings + ['rule_revision' => 0])->assertStatus(419);
        $this->post($store, $settings + $form)->assertStatus(303)->assertRedirect($detail);
        $rule = $this->rule($task);
        $this->assertTrue(Str::isUuid($rule->id));
        $this->assertDatabaseHas('work_task_recurrences', $settings + [
            'id' => $rule->id, 'template_task_id' => $task, 'revision' => 1, 'next_at' => $due->toDateTimeString(), 'disabled_at' => null,
        ]);
        $scheduled = $this->get($detail)->assertOk()->assertSeeText('Every day at 22:30 in America/New_York');
        $this->assertSame($due->toIso8601String(), $this->html($scheduled)->evaluate('string(//*[@data-work-recurrence]//time/@datetime)'));
        $this->post($store, $settings + $form)->assertStatus(409);
        $this->post($store, $settings + array_replace($form, ['rule_revision' => 1]))->assertStatus(303);
        $this->post($store, array_replace($settings, ['frequency' => 'weekly']) + array_replace($form, ['rule_revision' => 1]))->assertStatus(409);
        $this->assertDatabaseCount('work_task_recurrences', 1);
        $this->runWorker(0);
        $this->assertDatabaseCount('work_task_recurrence_occurrences', 0);

        $this->travelTo($due);
        $this->runWorker(1);
        $this->runWorker(0);
        $occurrence = DB::table('work_task_recurrence_occurrences')->sole();
        $this->assertSame($rule->id, $occurrence->recurrence_id);
        $this->assertSame($due->toDateTimeString(), $occurrence->scheduled_at);
        $this->assertNotSame($task, $occurrence->task_id);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $occurrence->task_id, 'project_id' => $project, 'created_by' => $owner->id, 'title' => 'Nightly production check',
            'description' => 'Review the delivered work.', 'status' => 'todo', 'priority' => 'high', 'start_date' => '2026-12-15',
            'assignee_user_id' => $assignee->id, 'reviewer_user_id' => $reviewer->id, 'review_required' => true,
            'deadline_kind' => 'none', 'due_on' => null, 'due_at' => null, 'revision' => 1,
        ]);
        $this->assertSame('2026-12-16', $this->rule($task)->next_local_date);

        DB::table('work_task_recurrences')->where('id', $rule->id)->update(['next_at' => $due->toDateTimeString(), 'next_local_date' => '2026-12-15']);
        $this->runWorker(0);
        $this->assertDatabaseCount('work_tasks', 2);
        $this->assertDatabaseCount('work_task_recurrence_occurrences', 1);
        $this->assertSame('2026-12-16', $this->rule($task)->next_local_date);
        $notices = DB::table('work_task_notices')->where('task_id', $occurrence->task_id);
        $this->assertSame(1, $notices->count());
        $this->assertDatabaseHas('work_task_notices', [
            'task_id' => $occurrence->task_id, 'recipient_user_id' => $assignee->id, 'kind' => 'assignment', 'status' => 'pending',
        ]);
        $this->assertEquals($templateBefore, DB::table('work_tasks')->where('id', $task)->first());

        $stopForm = $this->nativeForm($this->get($detail)->assertOk(), 'data-work-recurrence-stop', $stop);
        $this->assertSame('1', $stopForm['rule_revision']);
        $this->assertSame('DELETE', $stopForm['_method']);
        $this->post($stop, $stopForm)->assertStatus(303)->assertRedirect($detail);
        $this->post($stop, $stopForm)->assertStatus(409);
        $this->post($stop, array_replace($stopForm, ['rule_revision' => 2]))->assertStatus(303);
        $this->assertDatabaseHas('work_task_recurrences', ['id' => $rule->id, 'revision' => 2, 'disabled_at' => $due->toDateTimeString()]);
        $restart = $this->nativeForm($this->get($detail)->assertOk(), 'data-work-recurrence-form', $store);
        $this->assertSame('2', $restart['rule_revision']);
        $this->post($store, array_replace($settings, ['frequency' => 'weekly', 'next_local_date' => '2026-12-22']) + $restart)->assertStatus(303);
        $this->assertDatabaseHas('work_task_recurrences', ['id' => $rule->id, 'revision' => 3, 'frequency' => 'weekly', 'disabled_at' => null]);
        $this->assertDatabaseHas('work_task_recurrence_occurrences', ['recurrence_id' => $rule->id, 'task_id' => $occurrence->task_id]);
    }

    public function test_paused_projects_create_no_work_and_resume_skips_missed_slots(): void
    {
        $firstDue = CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC');
        $this->travelTo($firstDue->subHour());
        $owner = $this->account(User::ROLE_EDITOR);
        $project = $this->project($owner);
        $task = $this->template($project);
        $this->actingAsWithMfa($owner);
        $this->postJson(route('admin.work.tasks.recurrence.store', $task), [
            'rule_revision' => 0, 'frequency' => 'daily', 'timezone' => 'UTC', 'next_local_date' => '2026-12-15', 'local_time' => '12:00',
        ])->assertStatus(303);
        $lifecycle = route('admin.work.projects.lifecycle', $project);
        $this->patchJson($lifecycle, ['action' => 'pause', 'revision' => 1, 'reason' => 'Waiting for the project to reopen.'])->assertStatus(303);
        $this->get(route('admin.work.tasks.show', $task))->assertOk()->assertSeeText('Automatic task creation is paused for this project.');

        $this->travelTo($firstDue);
        $this->runWorker(0);
        $this->travelTo($firstDue->addDays(2)->addMinutes(30));
        $this->runWorker(0);
        $this->assertDatabaseCount('work_tasks', 1);
        $this->assertDatabaseCount('work_task_recurrence_occurrences', 0);
        $this->assertDatabaseCount('work_task_notices', 0);
        $this->assertSame($firstDue->toDateTimeString(), $this->rule($task)->next_at);

        $this->actingAsWithMfa($owner);
        $this->patchJson($lifecycle, ['action' => 'resume', 'revision' => 2, 'reason' => 'Resume future work.'])->assertStatus(303);
        $next = $firstDue->addDays(3);
        $this->assertSame($next->toDateTimeString(), $this->rule($task)->next_at);
        $this->runWorker(0);
        $this->travelTo($next);
        $this->runWorker(1);
        $this->runWorker(0);
        $occurrence = DB::table('work_task_recurrence_occurrences')->sole();
        $this->assertSame($next->toDateTimeString(), $occurrence->scheduled_at);
        $this->assertDatabaseHas('work_tasks', ['id' => $occurrence->task_id, 'status' => 'backlog', 'start_date' => '2026-12-18', 'assignee_user_id' => null]);
        $this->assertDatabaseCount('work_tasks', 2);
        $this->assertDatabaseCount('work_task_notices', 0);
    }

    public function test_rule_setup_validates_local_times_and_requires_current_project_management(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-01 00:00:00', 'UTC'));
        $owner = $this->account(User::ROLE_EDITOR);
        $other = $this->account(User::ROLE_EDITOR);
        $viewer = $this->account(User::ROLE_VIEWER);
        $admin = $this->account(User::ROLE_ADMIN);
        $client = $this->account('client');
        $client->grantWorkspaceRole(User::ROLE_ADMIN);
        $task = $this->template($this->project($owner), $other);
        $archived = $this->template($this->project($owner, ['archived_at' => '2026-02-28 00:00:00']), status: 'done');
        $foreignWorkspace = Workspace::query()->create(['slug' => 'recurrence-other', 'name' => 'Other recurrence workspace']);
        $foreign = $this->template($this->project($owner, ['workspace_id' => $foreignWorkspace->id]));
        $store = route('admin.work.tasks.recurrence.store', $task);
        $schedule = ['rule_revision' => 0, 'frequency' => 'weekly', 'timezone' => 'America/New_York', 'next_local_date' => '2026-11-01', 'local_time' => '01:30'];

        $this->actingAsWithMfa($other);
        $this->get(route('admin.work.tasks.show', $task))->assertOk()->assertDontSee('data-work-recurrence-form', false);
        $this->postJson($store, $schedule)->assertNotFound();
        $this->actingAsInPortal($viewer);
        $this->postJson($store, $schedule)->assertForbidden();
        $this->actingAsInPortal($client, Portal::Client);
        $this->postJson($store, $schedule)->assertForbidden();
        $this->actingAsWithMfa($admin);
        $this->postJson(route('admin.work.tasks.recurrence.store', $foreign), $schedule)->assertNotFound();
        $this->actingAsWithMfa($owner);
        $this->postJson(route('admin.work.tasks.recurrence.store', $archived), $schedule)->assertStatus(409);

        $this->postJson($store, array_replace($schedule, ['timezone' => 'Unknown/Timezone']))->assertUnprocessable()->assertJsonValidationErrors('timezone');
        $this->postJson($store, array_replace($schedule, ['rule_revision' => false]))->assertUnprocessable()->assertJsonValidationErrors('rule_revision');
        $this->postJson($store, array_replace($schedule, ['next_local_date' => '2026-02-28']))->assertUnprocessable()->assertJsonValidationErrors('next_local_date');
        $this->postJson($store, array_replace($schedule, ['next_local_date' => '2026-03-08', 'local_time' => '02:30']))
            ->assertUnprocessable()->assertJsonValidationErrors('local_time');
        $this->assertNull(WorkTaskRecurrences::occurrence('2026-03-08', '02:30', 'America/New_York'));
        $this->assertDatabaseCount('work_task_recurrences', 0);

        $this->postJson($store, $schedule)->assertStatus(303);
        $this->assertSame('2026-11-01 05:30:00', WorkTaskRecurrences::occurrence('2026-11-01', '01:30', 'America/New_York')?->toDateTimeString());
        $this->assertDatabaseHas('work_task_recurrences', [
            'template_task_id' => $task, 'revision' => 1, 'frequency' => 'weekly', 'timezone' => 'America/New_York',
            'next_local_date' => '2026-11-01', 'local_time' => '01:30', 'next_at' => '2026-11-01 05:30:00',
        ]);
        $this->assertDatabaseCount('work_task_recurrence_occurrences', 0);
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(User $owner, array $fields = []): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert($fields + [
            'id' => $id, 'workspace_id' => Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => 'Recurring production work', 'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function template(string $project, ?User $assignee = null, string $status = 'backlog'): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert([
            'id' => $id, 'project_id' => $project, 'assignee_user_id' => $assignee?->id, 'title' => 'Scheduled task template',
            'status' => $status, 'deadline_kind' => 'none', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function rule(string $task): stdClass
    {
        return DB::table('work_task_recurrences')->where('template_task_id', $task)->sole();
    }

    private function runWorker(int $created): void
    {
        $this->artisan('work:run-recurrences')->expectsOutput($created.' occurrence(s) created, 0 rule(s) held.')->assertExitCode(0);
    }

    private function nativeForm(TestResponse $page, string $marker, string $url): array
    {
        $xpath = $this->html($page);
        $list = $xpath->query('//form[@'.$marker.' and @action="'.$url.'"]');
        $this->assertCount(1, $list);
        $form = $list->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach (['_token', 'rule_revision', '_method'] as $name) {
            $value = $xpath->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            if ($value !== '') {
                $fields[$name] = $value;
            }
        }
        $this->assertArrayHasKey('_token', $fields);
        $this->assertArrayHasKey('rule_revision', $fields);

        return $fields;
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
