<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkReviewNotificationAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_assigned_task_is_notified_reviewed_revised_and_completed_in_one_workflow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 14:00:00', 'UTC'));
        Mail::fake();
        Notification::fake();
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $manager = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $reviewer = $this->staff(User::ROLE_VIEWER);
        $this->actingAsWithMfa($manager);
        $project = $this->idFrom($this->post(route('admin.work.projects.store'), [
            '_token' => session()->token(), 'submission_id' => Str::uuid()->toString(), 'title' => 'Review acceptance project',
        ])->assertStatus(303));
        $create = $this->get(route('admin.work.tasks.create', $project))->assertOk();
        [$store, $fields] = $this->form($create, '//form[@data-work-task-form]', ['_token', 'submission_id']);
        $this->assertSame(route('admin.work.tasks.store', $project), $store);
        $this->assertCount(1, $this->html($create)->query('//select[@name="assignee_id"]/option[@value="'.$assignee->id.'"]'));
        $this->assertCount(1, $this->html($create)->query('//select[@name="reviewer_id"]/option[@value="'.$reviewer->id.'"]'));
        $title = 'Reviewable launch deliverable';
        $input = $fields + [
            'title' => $title, 'status' => 'todo', 'assignee_id' => $assignee->id, 'reviewer_id' => $reviewer->id,
            'start_date' => '2026-12-15', 'deadline_kind' => 'date', 'due_date' => '2026-12-15',
        ];
        $task = $this->idFrom($this->post($store, $input)->assertStatus(303));
        $taskUrl = route('admin.work.tasks.show', $task);
        $this->post($store, $input)->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_tasks', [
            'id' => $task, 'project_id' => $project, 'status' => 'todo', 'revision' => 1, 'assignee_user_id' => $assignee->id,
            'review_required' => true, 'reviewer_user_id' => $reviewer->id, 'due_on' => '2026-12-15',
        ]);
        $this->assertDatabaseHas('work_task_notices', ['task_id' => $task, 'kind' => 'assignment', 'status' => 'pending']);
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $notices = DB::table('work_task_notices')->where('task_id', $task)->orderBy('kind')->get();
        $this->assertSame(['assignment', 'due_reminder'], $notices->pluck('kind')->all());
        foreach ($notices as $notice) {
            $this->assertSame($assignee->id, (int) $notice->recipient_user_id);
            $this->assertSame('delivered', $notice->status);
            $this->assertSame(1, (int) $notice->attempts);
        }

        $inbox = route('admin.work.notifications.index');
        $this->actingAsInPortal($reviewer);
        $this->get($taskUrl)->assertOk()->assertSeeText($title);
        $otherInbox = $this->get($inbox)->assertOk()->assertDontSee($title);
        $this->assertCount(0, $otherInbox->viewData('notices'));
        $this->actingAsInPortal($assignee);
        $delivered = $this->get($inbox)->assertOk()->assertSeeText('Task assignment')->assertSeeText('Due date reminder');
        $inboxHtml = $this->html($delivered);
        $this->assertCount(2, $inboxHtml->query('//*[@data-work-notice-row]//a[@href="'.$taskUrl.'"]'));
        $this->assertCount(2, $inboxHtml->query('//*[@data-work-notice-status and normalize-space(.)="Delivered"]'));

        $this->transition($task, 'start', 1, 'in_progress');
        $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'start', 'revision' => 1], $this->csrf())->assertStatus(409);
        $this->transition($task, 'submit_review', 2, 'in_review');
        $this->actingAsInPortal($reviewer);
        $reason = 'Add the agreed delivery checklist confirmation.';
        $this->transition($task, 'request_changes', 3, 'in_progress', $reason);

        $this->actingAsInPortal($assignee);
        $returned = $this->get($taskUrl)->assertOk()->assertSeeText($reason);
        [$stepStore, $stepFields] = $this->form($returned, '//form[@data-work-checklist-create]', ['_token', 'submission_id']);
        $this->assertSame(route('admin.work.tasks.checklist.store', $task), $stepStore);
        $this->post($stepStore, $stepFields + ['title' => 'Confirm the delivery revision'])->assertStatus(303)->assertRedirect($taskUrl);
        $step = DB::table('work_task_checklist_items')->where('task_id', $task)->sole();
        $this->patchJson(route('admin.work.tasks.checklist.update', [$task, $step->id]), ['revision' => 1, 'checked' => true], $this->csrf())
            ->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_task_checklist_items', ['id' => $step->id, 'is_checked' => true, 'created_by' => $assignee->id]);
        $this->get($taskUrl)->assertOk()->assertViewHas('checklistProgress', ['done' => 1, 'total' => 1]);
        $this->transition($task, 'submit_review', 4, 'in_review');
        $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'approve_review', 'revision' => 5], $this->csrf())->assertForbidden();

        $this->actingAsInPortal($reviewer);
        $this->patchJson(route('admin.work.tasks.transition', $task), ['action' => 'approve_review', 'revision' => 3], $this->csrf())->assertStatus(409);
        $this->transition($task, 'approve_review', 5, 'done');
        $historyPage = $this->get($taskUrl)->assertOk()->assertSeeText($reason);
        $this->assertCount(5, $this->html($historyPage)->query('//*[@data-work-task-history-entry]'));
        $history = DB::table('work_task_transitions')->where('task_id', $task)->orderBy('revision')->get();
        $this->assertSame([
            [2, $assignee->id, 'start', 'todo', 'in_progress', null],
            [3, $assignee->id, 'submit_review', 'in_progress', 'in_review', null],
            [4, $reviewer->id, 'request_changes', 'in_review', 'in_progress', $reason],
            [5, $assignee->id, 'submit_review', 'in_progress', 'in_review', null],
            [6, $reviewer->id, 'approve_review', 'in_review', 'done', null],
        ], $history->map(static fn ($row): array => [
            (int) $row->revision, (int) $row->actor_user_id, $row->action, $row->old_status, $row->new_status, $row->reason,
        ])->all());
        $this->assertSame(5, $history->whereNotNull('created_at')->count());
        $this->artisan('work:deliver-notices')->assertSuccessful();
        $this->assertEquals($notices->all(), DB::table('work_task_notices')->where('task_id', $task)->orderBy('kind')->get()->all());
        $this->assertDatabaseCount('work_task_notices', 2);
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    private function transition(string $task, string $action, int $before, string $next, ?string $reason = null): void
    {
        $taskUrl = route('admin.work.tasks.show', $task);
        $page = $this->get($taskUrl)->assertOk();
        [$url, $fields] = $this->form($page, '//form[@data-work-transition-action="'.$action.'"]', ['_token', '_method', 'action', 'revision']);
        $this->assertSame(route('admin.work.tasks.transition', $task), $url);
        $this->assertSame('PATCH', $fields['_method']);
        $this->assertSame($action, $fields['action']);
        $this->assertSame((string) $before, $fields['revision']);
        $this->post($url, $reason === null ? $fields : $fields + ['reason' => $reason])->assertStatus(303)->assertRedirect($taskUrl);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'status' => $next, 'revision' => $before + 1]);
    }

    private function csrf(): array
    {
        return ['X-CSRF-TOKEN' => session()->token()];
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function idFrom(TestResponse $response): string
    {
        $id = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertTrue(Str::isUuid($id));

        return $id;
    }

    private function form(TestResponse $page, string $selector, array $names): array
    {
        $html = $this->html($page);
        $forms = $html->query($selector);
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $values = [];
        foreach ($names as $name) {
            $values[$name] = $html->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $values[$name]);
        }

        return [$form->getAttribute('action'), $values];
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
