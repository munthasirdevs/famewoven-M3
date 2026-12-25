<?php

namespace Tests\Feature;

use App\Enums\Portal;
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

class WorkTaskDiscussionTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_discussion_and_mentions_inherit_task_scope_without_changing_task_revision(): void
    {
        $owner = $this->account(User::ROLE_EDITOR);
        $assignee = $this->account(User::ROLE_VIEWER);
        $reviewer = $this->account(User::ROLE_VIEWER);
        $outsider = $this->account(User::ROLE_VIEWER);
        $task = $this->task($this->project($owner), [
            'assignee_user_id' => $assignee->id, 'review_required' => true, 'reviewer_user_id' => $reviewer->id,
        ]);
        $detail = route('admin.work.tasks.show', $task);
        $store = route('admin.work.tasks.comments.store', $task);
        $this->actingAsWithMfa($owner);
        $page = $this->get($detail)->assertOk();
        [$action, $fields] = $this->form($page, 'data-work-comment-form', ['_token', 'submission_id']);
        $this->assertSame($store, $action);
        $this->assertTrue(Str::isUuid($fields['submission_id']));
        $body = 'Internal <em>revision wording</em> for the team.';
        $payload = $fields + ['body' => $body, 'mention_id' => $assignee->id];
        $this->post($action, $payload)->assertStatus(303)->assertRedirect($detail);
        $this->post($action, $payload)->assertStatus(303)->assertRedirect($detail);
        $this->postJson($store, array_replace($payload, ['body' => 'Changed repeated comment']))->assertStatus(409);
        $this->postJson($store, [
            'submission_id' => Str::uuid()->toString(), 'body' => 'This mention should fail.', 'mention_id' => $outsider->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('mention_id');
        $entry = DB::table('work_task_comments')->where('task_id', $task)->sole();
        $this->assertSame($body, $entry->body);
        $this->assertSame($owner->id, (int) $entry->author_user_id);
        $this->assertNull($entry->client_share_id);
        $this->assertDatabaseHas('work_task_comment_mentions', ['comment_id' => $entry->id, 'mentioned_user_id' => $assignee->id]);
        $this->assertDatabaseCount('work_task_comment_mentions', 1);

        foreach ([$assignee, $reviewer] as $participant) {
            $this->actingAsInPortal($participant);
            $thread = $this->get($detail)->assertOk()->assertSee($body)->assertDontSee($body, false);
            $this->assertStringContainsString('Internal', $this->html($thread)->evaluate('normalize-space(//*[@data-work-comment-row]//*[@data-work-comment-visibility])'));
            $this->postJson($store, ['submission_id' => Str::uuid()->toString(), 'body' => 'An authorized participant reply.'])->assertStatus(303);
        }
        $this->actingAsInPortal($outsider);
        $this->get($detail)->assertNotFound()->assertDontSee('revision wording');
        $this->postJson($store, ['submission_id' => Str::uuid()->toString(), 'body' => 'A reply outside scope.'])->assertNotFound();
        $this->assertDatabaseCount('work_task_comments', 3);
        $this->assertDatabaseCount('work_task_client_shares', 0);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 1]);
    }

    public function test_staff_and_each_client_see_only_their_authorized_discussion_and_curated_task_details(): void
    {
        $this->enableForgeryChecks();
        $owner = $this->account(User::ROLE_EDITOR);
        $admin = $this->account(User::ROLE_ADMIN);
        $first = $this->account('client');
        $second = $this->account('client');
        $first->grantWorkspaceRole(User::ROLE_EDITOR);
        $project = $this->project($owner);
        $task = $this->task($project);
        $unshared = $this->task($project, ['title' => 'Private sibling deliverable']);
        $staffDetail = route('admin.work.tasks.show', $task);
        $shareUrl = route('admin.work.tasks.shares.store', $task);
        $this->actingAsWithMfa($owner);
        $this->assertCount(0, $this->html($this->get($staffDetail)->assertOk())->query('//*[@data-work-share-form]'));
        $this->postJson($shareUrl, $this->shareFields($first, 1, 'Unauthorized title'), $this->csrf())->assertForbidden();
        $this->assertDatabaseCount('work_task_client_shares', 0);

        $this->actingAsWithMfa($admin);
        [$action, $native] = $this->form($this->get($staffDetail)->assertOk(), 'data-work-share-form', ['_token', 'revision']);
        $this->assertSame($shareUrl, $action);
        $this->assertSame('1', $native['revision']);
        $fields = $this->shareFields($first, 1, 'Curated first deliverable') + ['_token' => $native['_token']];
        $withoutCsrf = $fields;
        unset($withoutCsrf['_token']);
        $this->post($action, $withoutCsrf)->assertStatus(419);
        $this->post($action, $fields)->assertStatus(303)->assertRedirect($staffDetail);
        $firstShare = $this->shareId($task, $first);
        $this->post($action, array_replace($fields, ['revision' => 2]))->assertStatus(303)->assertRedirect($staffDetail);
        $this->postJson($action, array_replace($fields, ['revision' => 2, 'client_summary' => 'Changed grant content']), $this->csrf())->assertStatus(409);
        $secondShare = $this->share($task, $second, 2, 'Curated second deliverable');
        $this->assertNotSame($firstShare, $secondShare);
        $this->assertDatabaseCount('work_task_client_shares', 2);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 3]);

        $this->staffComment($task, 'Private staff discussion')->assertStatus(303);
        $this->staffComment($task, 'Reply for the first client only', $firstShare)->assertStatus(303);
        $this->staffComment($task, 'Reply for the second client only', $secondShare)->assertStatus(303);
        $this->staffComment($task, 'Shared comments cannot mention internal staff', $firstShare, $owner->id)
            ->assertUnprocessable()->assertJsonValidationErrors('mention_id');
        $this->staffComment($unshared, 'A comment cannot use a grant from a different task', $firstShare)
            ->assertUnprocessable()->assertJsonValidationErrors('client_share_id');
        $this->get($staffDetail)->assertOk()->assertSeeText('Private staff discussion')->assertSeeText('Reply for the first client only')
            ->assertSeeText('Reply for the second client only');

        $clientUrl = route('portal.client.work.tasks.show', $task);
        $clientPost = route('portal.client.work.tasks.comments.store', $task);
        $this->actingAsWithMfa($first);
        $this->get($clientUrl)->assertForbidden();
        $this->actingAsInPortal($first, Portal::Client);
        $list = $this->get(route('portal.client.work.index'))->assertOk()->assertSeeText('Curated first deliverable')
            ->assertDontSee('Curated second deliverable')->assertDontSee('Private sibling deliverable');
        $this->assertCount(1, $this->html($list)->query('//*[@data-client-work]//a[@href="'.$clientUrl.'"]'));
        $preview = $this->get($clientUrl)->assertOk()->assertSeeText('Curated first deliverable')->assertSeeText('Summary of Curated first deliverable')
            ->assertSeeText('In progress')->assertSeeText('Reply for the first client only');
        $this->assertTrue($preview->headers->hasCacheControlDirective('no-store'));
        $this->assertCount(1, $this->html($preview)->query('//*[@data-client-work-task]'));
        foreach (['Private project title', 'Private project purpose', 'Internal task title', 'Secret staff task description',
            'Private staff discussion', 'Curated second deliverable', 'Reply for the second client only', 'Private sibling deliverable'] as $private) {
            $preview->assertDontSee($private);
        }
        $this->get(route('portal.client.work.tasks.show', $unshared))->assertNotFound();

        [$replyAction, $reply] = $this->form($preview, 'data-client-work-comment-form', ['_token', 'submission_id']);
        $this->assertSame($clientPost, $replyAction);
        $this->assertCount(0, $this->html($preview)->query('//form[@data-client-work-comment-form]//*[@name="client_share_id" or @name="mention_id"]'));
        $reply += ['body' => 'First client <em>response</em>'];
        $this->postJson($replyAction, $reply + ['client_share_id' => $secondShare, 'mention_id' => $owner->id], $this->csrf())
            ->assertUnprocessable()->assertJsonValidationErrors(['client_share_id', 'mention_id']);
        $this->assertDatabaseCount('work_task_comments', 3);
        $this->post($replyAction, $reply)->assertStatus(303)->assertRedirect($clientUrl);
        $this->post($replyAction, $reply)->assertStatus(303)->assertRedirect($clientUrl);
        $this->postJson($replyAction, array_replace($reply, ['body' => 'Changed client replay']), $this->csrf())->assertStatus(409);
        $this->assertDatabaseHas('work_task_comments', [
            'task_id' => $task, 'author_user_id' => $first->id, 'client_share_id' => $firstShare, 'body' => $reply['body'],
        ]);
        $this->get($clientUrl)->assertOk()->assertSee($reply['body'])->assertDontSee($reply['body'], false);

        $this->actingAsInPortal($second, Portal::Client);
        $secondPage = $this->get(route('portal.client.work.tasks.show', ['task' => $task, 'client_share_id' => $firstShare]))->assertOk();
        $secondPage->assertSeeText('Curated second deliverable')->assertSeeText('Reply for the second client only')
            ->assertDontSee('Curated first deliverable')->assertDontSee('Reply for the first client only')->assertDontSee('First client');
        $this->get($staffDetail)->assertForbidden();
        $this->assertDatabaseCount('work_task_comments', 4);
        $this->assertDatabaseCount('work_task_comment_mentions', 0);
        $this->assertDatabaseCount('work_task_activity', 2);
    }

    public function test_revocation_removes_access_immediately_and_a_fresh_grant_cannot_resurrect_older_comments(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $client = $this->account('client');
        $task = $this->task($this->project($admin));
        $staffDetail = route('admin.work.tasks.show', $task);
        $clientDetail = route('portal.client.work.tasks.show', $task);
        $replyUrl = route('portal.client.work.tasks.comments.store', $task);
        $this->actingAsWithMfa($admin);
        $first = $this->share($task, $client, 1, 'Original curated title');
        $this->staffComment($task, 'Historical staff comment', $first)->assertStatus(303);
        $this->actingAsInPortal($client, Portal::Client);
        $this->get($clientDetail)->assertOk()->assertSeeText('Historical staff comment');
        $oldReply = ['submission_id' => Str::uuid()->toString(), 'body' => 'Historical client reply'];
        $this->postJson($replyUrl, $oldReply)->assertStatus(303);

        $this->actingAsWithMfa($admin);
        $revoke = route('admin.work.tasks.shares.destroy', [$task, $first]);
        $this->deleteJson($revoke, ['revision' => 1])->assertStatus(409);
        [$action, $native] = $this->form($this->get($staffDetail)->assertOk(), 'data-work-share-revoke', ['_token', '_method', 'revision']);
        $this->assertSame($revoke, $action);
        $this->assertSame('DELETE', $native['_method']);
        $this->assertSame('2', $native['revision']);
        $this->post($action, $native)->assertStatus(303)->assertRedirect($staffDetail);
        $this->assertDatabaseMissing('work_task_client_shares', ['id' => $first]);
        $this->assertDatabaseHas('work_tasks', ['id' => $task, 'revision' => 3]);

        $this->actingAsInPortal($client, Portal::Client);
        $this->get(route('portal.client.work.index'))->assertOk()->assertDontSee('Original curated title');
        $this->get($clientDetail)->assertNotFound()->assertDontSee('Historical staff comment');
        $this->postJson($replyUrl, $oldReply)->assertNotFound();
        $this->assertDatabaseCount('work_task_comments', 2);

        $this->actingAsWithMfa($admin);
        $second = $this->share($task, $client, 3, 'Restored curated title');
        $this->assertNotSame($first, $second);
        $this->staffComment($task, 'New grant discussion', $second)->assertStatus(303);
        $this->actingAsInPortal($client, Portal::Client);
        $this->get($clientDetail)->assertOk()->assertSeeText('Restored curated title')->assertSeeText('New grant discussion')
            ->assertDontSee('Original curated title')->assertDontSee('Historical staff comment')->assertDontSee('Historical client reply');
        $this->postJson($replyUrl, $oldReply)->assertStatus(409);
        $this->assertDatabaseHas('work_task_comments', ['task_id' => $task, 'client_share_id' => $first, 'body' => 'Historical client reply']);
        $this->assertDatabaseMissing('work_task_comments', ['task_id' => $task, 'client_share_id' => $second, 'body' => 'Historical client reply']);

        $history = DB::table('work_task_activity')->where('task_id', $task)->orderBy('revision')->get();
        $this->assertSame([2, 3, 4], $history->pluck('revision')->all());
        $this->assertSame(['visibility_added', 'visibility_removed', 'visibility_added'], $history->pluck('action')->all());
        foreach ([[$first, null, $client->id, null], [null, $first, null, $client->id], [$second, null, $client->id, null]] as $index => $values) {
            [$newShare, $oldShare, $newClient, $oldClient] = $values;
            $this->assertSame($admin->id, (int) $history[$index]->actor_user_id);
            $this->assertEquals([
                'client_user_id' => ['old' => $oldClient, 'new' => $newClient], 'client_share_id' => ['old' => $oldShare, 'new' => $newShare],
            ], json_decode($history[$index]->changes, true, flags: JSON_THROW_ON_ERROR));
        }
    }

    public function test_shared_task_keeps_internal_comments_attachments_and_other_projects_private(): void
    {
        $admin = $this->account(User::ROLE_SUPER_ADMIN);
        $client = $this->account('client');
        $otherClient = $this->account('client');
        $this->actingAsWithMfa($admin);
        $project = $this->project($admin);
        $otherProject = $this->project($admin);
        $shared = $this->task($project);
        $other = $this->task($otherProject);
        $grant = $this->share($shared, $client, 1, 'Client campaign review');
        $this->share($other, $otherClient, 1, 'Separate client project');
        $this->staffComment($shared, 'Private planning discussion')->assertStatus(303);
        $this->staffComment($shared, 'Approved message to this client', $grant)->assertStatus(303);

        $this->actingAsInPortal($client, Portal::Client);
        $this->get(route('portal.client.work.index'))->assertOk()->assertSeeText('Client campaign review')
            ->assertDontSeeText('Separate client project');
        $detail = route('portal.client.work.tasks.show', $shared);
        $this->get($detail)->assertOk()->assertSeeText('Approved message to this client')
            ->assertDontSeeText('Private planning discussion')->assertDontSee('Private project title')
            ->assertDontSeeText('Attachments');
        $this->get(route('portal.client.work.tasks.show', $other))->assertNotFound();
        $this->get($detail.'/attachments/'.Str::uuid())->assertNotFound();
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(User $owner): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => 'Private project title', 'description' => 'Private project purpose', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function task(string $project, array $values = []): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert(array_replace([
            'id' => $id, 'project_id' => $project, 'title' => 'Internal task title', 'description' => 'Secret staff task description',
            'status' => 'in_progress', 'deadline_kind' => 'none', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ], $values));

        return $id;
    }

    private function shareFields(User $client, int $revision, string $title): array
    {
        return ['client_user_id' => $client->id, 'revision' => $revision, 'client_title' => $title, 'client_summary' => 'Summary of '.$title];
    }

    private function share(string $task, User $client, int $revision, string $title): string
    {
        $this->postJson(route('admin.work.tasks.shares.store', $task), $this->shareFields($client, $revision, $title), $this->csrf())->assertStatus(303);

        return $this->shareId($task, $client);
    }

    private function shareId(string $task, User $client): string
    {
        return DB::table('work_task_client_shares')->where('task_id', $task)->where('client_user_id', $client->id)->sole()->id;
    }

    private function staffComment(string $task, string $body, ?string $share = null, ?int $mention = null): TestResponse
    {
        return $this->postJson(route('admin.work.tasks.comments.store', $task), [
            'body' => $body, 'submission_id' => Str::uuid()->toString(), 'client_share_id' => $share, 'mention_id' => $mention,
        ], $this->csrf());
    }

    private function csrf(): array
    {
        return ['X-CSRF-TOKEN' => session()->token()];
    }

    private function enableForgeryChecks(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    private function form(TestResponse $page, string $marker, array $names): array
    {
        $html = $this->html($page);
        $forms = $html->query('//form[@'.$marker.']');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $fields = [];
        foreach ($names as $name) {
            $fields[$name] = $html->evaluate('string(.//input[@name="'.$name.'"]/@value)', $form);
            $this->assertNotSame('', $fields[$name]);
        }

        return [$form->getAttribute('action'), $fields];
    }

    private function html(TestResponse $page): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
