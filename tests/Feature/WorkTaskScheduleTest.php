<?php

namespace Tests\Feature;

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

class WorkTaskScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_editors_compare_due_date_changes_without_losing_the_first_saved_revision(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR);
        $administrator = $this->staff(User::ROLE_ADMIN);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $task = $this->task($owner, $assignee);
        $ownerBrowser = $this->persistBrowser($owner);
        $adminBrowser = $this->persistBrowser($administrator);
        $this->assertNotSame($ownerBrowser, $adminBrowser);

        $edit = route('admin.work.tasks.schedule.edit', $task);
        $update = route('admin.work.tasks.schedule.update', $task);
        $detail = route('admin.work.tasks.show', $task);
        $original = ['start_date' => '2026-12-01', 'deadline_kind' => 'date', 'due_on' => '2026-12-15', 'due_at' => null, 'due_timezone' => null];
        $this->useBrowser($ownerBrowser);
        $this->get($detail)->assertOk()->assertSee('data-work-schedule-edit', false)->assertSee($edit);
        $firstEditor = $this->get($edit)->assertOk()->assertViewHas('schedule', $original);
        $this->assertPrivateNoStore($firstEditor);
        $firstForm = $this->patchForm($firstEditor, $update);
        $this->useBrowser($adminBrowser);
        $secondForm = $this->patchForm($this->get($edit)->assertOk()->assertViewHas('schedule', $original), $update);
        $this->assertSame('1', $firstForm['revision']);
        $this->assertSame('1', $secondForm['revision']);
        $this->assertNotSame($firstForm['_token'], $secondForm['_token']);

        $firstSchedule = ['start_date' => '2026-12-04', 'deadline_kind' => 'date', 'due_date' => '2026-12-19'];
        $proposal = ['start_date' => '2026-12-05', 'deadline_kind' => 'time', 'due_date' => '2026-12-22', 'due_time' => '21:45'];
        $this->useBrowser($ownerBrowser);
        $withoutCsrf = $firstForm;
        unset($withoutCsrf['_token']);
        $this->post($update, $withoutCsrf + $firstSchedule)->assertStatus(419);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 1, 'due_on' => '2026-12-15']);
        $this->post($update, $firstForm + $firstSchedule)->assertStatus(303)->assertRedirect($detail);
        $current = ['start_date' => '2026-12-04', 'deadline_kind' => 'date', 'due_on' => '2026-12-19', 'due_at' => null, 'due_timezone' => null];
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 2] + $current);

        $this->useBrowser($adminBrowser);
        $comparison = $this->post($update, $secondForm + $proposal)->assertStatus(409)
            ->assertSee('data-work-schedule-conflict', false)->assertSeeText('2026-12-19')->assertSeeText('2026-12-22');
        $this->assertPrivateNoStore($comparison);
        $html = $this->html($comparison);
        $this->assertStringContainsString('2026-12-19', $html->evaluate('normalize-space(//*[@data-work-schedule-version="current"])'));
        $this->assertStringContainsString('2026-12-22', $html->evaluate('normalize-space(//*[@data-work-schedule-version="proposed"])'));
        $normalized = ['start_date' => '2026-12-05', 'deadline_kind' => 'time', 'due_on' => null, 'due_at' => '2026-12-22 21:45:00', 'due_timezone' => 'UTC'];
        $json = $this->patchJson($update, ['revision' => 1] + $proposal, ['X-CSRF-TOKEN' => $secondForm['_token']])->assertStatus(409);
        $json->assertJsonPath('current_revision', 2)->assertJsonPath('current', $current)->assertJsonPath('proposed', $normalized);
        $this->assertPrivateNoStore($json);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 2] + $current);
        $this->assertDatabaseCount('work_task_activity', 1);

        $scope = '//*[@data-work-schedule-conflict]';
        $reapply = $this->patchForm($comparison, $update, $scope);
        $this->assertSame('2', $reapply['revision']);
        $form = $scope.'//form[@action="'.$update.'"]';
        $renderedProposal = [
            'start_date' => $html->evaluate('string('.$form.'//input[@name="start_date"]/@value)'),
            'deadline_kind' => $html->evaluate('string('.$form.'//select[@name="deadline_kind"]/option[@selected]/@value)'),
            'due_date' => $html->evaluate('string('.$form.'//input[@name="due_date"]/@value)'),
            'due_time' => $html->evaluate('string('.$form.'//input[@name="due_time"]/@value)'),
        ];
        $this->assertSame($proposal, $renderedProposal);
        $this->post($update, $reapply + $renderedProposal)->assertStatus(303)->assertRedirect($detail);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $task, 'revision' => 3, 'assignee_user_id' => $assignee->id, 'status' => 'in_progress', 'priority' => 'high',
        ] + $normalized);
        $this->get($detail)->assertOk()->assertSeeText('2026-12-22 21:45 UTC');
        $history = DB::table('work_task_activity')->where('task_id', $task)->orderBy('revision')->get();
        $this->assertSame(['schedule_changed', 'schedule_changed'], $history->pluck('action')->all());
        $this->assertSame([2, 3], $history->pluck('revision')->all());
        $this->assertSame([$owner->id, $administrator->id], $history->pluck('actor_user_id')->all());
        $this->assertEquals([
            'start_date' => ['old' => '2026-12-01', 'new' => '2026-12-04'],
            'due_on' => ['old' => '2026-12-15', 'new' => '2026-12-19'],
        ], json_decode($history[0]->changes, true, flags: JSON_THROW_ON_ERROR));
        $this->assertEquals([
            'start_date' => ['old' => '2026-12-04', 'new' => '2026-12-05'], 'deadline_kind' => ['old' => 'date', 'new' => 'time'],
            'due_on' => ['old' => '2026-12-19', 'new' => null], 'due_at' => ['old' => null, 'new' => '2026-12-22 21:45:00'],
            'due_timezone' => ['old' => null, 'new' => 'UTC'],
        ], json_decode($history[1]->changes, true, flags: JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('work_task_transitions', 0);
    }

    public function test_schedule_edits_require_current_management_rights_a_valid_date_and_an_active_task(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $otherEditor = $this->staff(User::ROLE_EDITOR);
        $task = $this->task($owner, $assignee);
        $edit = route('admin.work.tasks.schedule.edit', $task);
        $update = route('admin.work.tasks.schedule.update', $task);
        $same = ['revision' => 1, 'start_date' => '2026-12-01', 'deadline_kind' => 'date', 'due_date' => '2026-12-15'];
        $change = array_replace($same, ['due_date' => '2026-12-22']);

        $this->actingAsInPortal($assignee);
        $this->get($edit)->assertForbidden();
        $this->patchJson($update, $change)->assertForbidden();
        $this->actingAsWithMfa($otherEditor);
        $this->get($edit)->assertNotFound();
        $this->patchJson($update, $change)->assertNotFound();
        $this->actingAsWithMfa($owner);
        $this->patchJson($update, array_replace($same, ['due_date' => '2026-02-31']))->assertUnprocessable()->assertJsonValidationErrors('due_date');
        $this->patchJson($update, array_replace($same, ['deadline_kind' => 'time']))->assertUnprocessable()->assertJsonValidationErrors('due_time');
        $this->patchJson($update, $same)->assertStatus(303)->assertRedirect(route('admin.work.tasks.show', $task));
        $this->assertDatabaseCount('work_task_activity', 0);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 1, 'due_on' => '2026-12-15']);

        $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'complete', 'revision' => 1])->assertStatus(303);
        $this->get($edit)->assertStatus(409);
        $this->patchJson($update, array_replace($change, ['revision' => 2]))->assertStatus(409);
        $this->assertDatabaseCount('work_task_activity', 0);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 2, 'status' => 'done', 'due_on' => '2026-12-15']);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function task(User $owner, User $assignee): string
    {
        $project = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $project, 'workspace_id' => Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => 'Scheduling project', 'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $project),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $task = Str::uuid()->toString();
        DB::table('work_tasks')->insert([
            'id' => $task, 'project_id' => $project, 'created_by' => $owner->id, 'assignee_user_id' => $assignee->id,
            'title' => 'Scheduling task', 'status' => 'in_progress', 'priority' => 'high', 'start_date' => '2026-12-01',
            'deadline_kind' => 'date', 'due_on' => '2026-12-15', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $task), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $task;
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

    private function patchForm(TestResponse $page, string $action, string $scope = ''): array
    {
        $html = $this->html($page);
        $forms = $html->query($scope.'//form[@action="'.$action.'"]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach (['_token', '_method', 'revision'] as $name) {
            $fields[$name] = $html->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $fields[$name]);
        }
        $this->assertSame('PATCH', $fields['_method']);

        return $fields;
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function assertPrivateNoStore(TestResponse $page): void
    {
        $this->assertTrue($page->headers->hasCacheControlDirective('private'));
        $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
    }
}
