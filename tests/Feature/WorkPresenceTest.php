<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkPresenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_presence_uses_latest_check_and_interaction_without_changing_work_or_extending_the_session(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 14:35:27', 'UTC');
        $this->travelTo($start);
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $owner = $this->staff(User::ROLE_EDITOR);
        $project = $this->project($owner);
        $task = $this->task($project, ['assignee_user_id' => $owner->id]);
        $before = DB::table('work_tasks')->where('id', $task)->first();
        $this->actingAsWithMfa($owner);
        $sessionUrl = route('portal.session.status');
        $expiresAt = $this->getJson($sessionUrl)->assertOk()->json('expires_at');
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'unknown')]]);

        $heartbeat = route('admin.work.presence.heartbeat');
        $this->postJson($heartbeat, ['interacted' => true])->assertStatus(419);
        $this->postJson($heartbeat, ['interacted' => 'not a boolean'], $this->csrf())->assertUnprocessable()->assertJsonValidationErrors('interacted');
        $this->assertDatabaseCount('work_presence', 0);
        $this->heartbeat(false)->assertOk()->assertExactJson(['accepted' => true]);
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'away')]]);
        $this->assertDatabaseHas('work_presence', ['user_id' => $owner->id, 'checked_at' => $start->toDateTimeString(), 'interacted_at' => null]);

        $activeAt = $start->addSecond();
        $this->travelTo($activeAt);
        $this->heartbeat(true)->assertOk()->assertExactJson(['accepted' => true]);
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'active_recently')]]);
        $lastCheck = $activeAt->addSeconds(119);
        $this->travelTo($lastCheck);
        $this->heartbeat(false)->assertOk();
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'active_recently')]]);

        $this->travelTo($activeAt->addSeconds(120));
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'away')]]);
        $this->travelTo($lastCheck->addSeconds(119));
        $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'away')]]);
        $this->travelTo($lastCheck->addSeconds(120));
        $offline = $this->contacts($project)->assertOk()->assertExactJson(['contacts' => [$this->contact($owner, 'offline')]]);
        $this->assertTrue($offline->headers->hasCacheControlDirective('no-store'));
        $this->getJson($sessionUrl)->assertOk()->assertJsonPath('expires_at', $expiresAt);
        $this->assertEqualsCanonicalizing([
            'workspace_id', 'user_id', 'auth_epoch', 'checked_at', 'interacted_at', 'manual_availability',
        ], Schema::getColumnListing('work_presence'));
        $this->assertDatabaseCount('work_presence', 1);
        $this->assertDatabaseHas('work_presence', [
            'workspace_id' => Workspace::defaultId(), 'user_id' => $owner->id, 'checked_at' => $lastCheck->toDateTimeString(),
            'interacted_at' => $activeAt->toDateTimeString(),
        ]);
        $this->assertEquals($before, DB::table('work_tasks')->where('id', $task)->first());
        $this->assertDatabaseCount('work_task_activity', 0);
        $this->assertDatabaseCount('work_task_transitions', 0);
    }

    public function test_project_presence_is_limited_to_managers_and_current_operational_contacts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 14:35:27', 'UTC'));
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $reviewer = $this->staff(User::ROLE_EDITOR);
        $admin = $this->staff(User::ROLE_ADMIN);
        $optional = $this->staff(User::ROLE_VIEWER);
        $finished = $this->staff(User::ROLE_VIEWER);
        $suspended = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended']);
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $client->grantWorkspaceRole(User::ROLE_ADMIN);
        $project = $this->project($owner);
        $this->task($project, ['assignee_user_id' => $assignee->id, 'review_required' => true, 'reviewer_user_id' => $reviewer->id]);
        $this->task($project, ['review_required' => false, 'reviewer_user_id' => $optional->id]);
        $this->task($project, ['status' => 'done', 'assignee_user_id' => $finished->id]);
        $this->task($project, ['assignee_user_id' => $suspended->id]);
        $otherWorkspace = Workspace::query()->create(['slug' => 'presence-other-workspace', 'name' => 'Other presence workspace']);
        $foreign = $this->project($owner, $otherWorkspace->id);
        $this->task($foreign, ['assignee_user_id' => $optional->id]);

        $this->actingAsInPortal($assignee);
        $this->heartbeat(true)->assertOk();
        $this->contacts($project)->assertForbidden();
        $this->actingAsWithMfa($reviewer);
        $this->contacts($project)->assertNotFound()->assertDontSee($assignee->name);
        $this->actingAsInPortal($client, Portal::Client);
        $this->contacts($project)->assertForbidden();
        $this->heartbeat(true)->assertForbidden();

        $expected = [$this->contact($owner, 'unknown'), $this->contact($assignee, 'active_recently'), $this->contact($reviewer, 'unknown')];
        foreach ([$owner, $admin] as $manager) {
            $this->actingAsWithMfa($manager);
            $page = $this->contacts($project)->assertOk();
            $this->assertEqualsCanonicalizing($expected, $page->json('contacts'));
            $this->assertTrue($page->headers->hasCacheControlDirective('private'));
            $this->assertSame(['contacts'], array_keys($page->json()));
            $this->contacts($foreign)->assertNotFound()->assertDontSee($optional->name);
        }

        $assignee->forceFill(['auth_epoch' => Str::random(64)])->save();
        $this->assertSame('unknown', collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id')[$assignee->id]['state']);
        $this->actingAsInPortal($assignee->fresh());
        $this->heartbeat(false)->assertOk();
        $this->actingAsWithMfa($owner);
        $this->assertSame('away', collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id')[$assignee->id]['state']);
        $this->assertDatabaseCount('work_presence', 1);
        $this->assertDatabaseHas('work_presence', ['user_id' => $assignee->id, 'auth_epoch' => $assignee->auth_epoch, 'interacted_at' => null]);
    }

    public function test_project_contacts_keep_the_response_shape_across_bounded_pages(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $project = $this->project($owner);
        for ($index = 1; $index <= 25; $index++) {
            $assignee = $this->staff(User::ROLE_VIEWER);
            $assignee->update(['name' => sprintf('Contact %02d', $index)]);
            $this->task($project, ['assignee_user_id' => $assignee->id]);
        }

        $this->actingAsWithMfa($owner);
        $this->contacts($project)->assertOk()->assertJsonCount(25, 'contacts')->assertHeader('X-Contacts-Has-More', '1');
        $this->getJson(route('admin.work.presence.project', ['project' => $project, 'contacts_page' => 2]), ['Sec-Fetch-Mode' => 'cors'])
            ->assertOk()->assertJsonCount(1, 'contacts')->assertHeader('X-Contacts-Has-More', '0');
    }

    public function test_unavailable_presence_storage_returns_unknown_without_mutating_task_state(): void
    {
        $owner = $this->staff(User::ROLE_EDITOR);
        $project = $this->project($owner);
        $task = $this->task($project, ['assignee_user_id' => $owner->id]);
        $before = DB::table('work_tasks')->where('id', $task)->first();
        $this->actingAsWithMfa($owner);
        Schema::rename('work_presence', 'presence_unavailable_fixture');
        try {
            foreach ([$this->contacts($project), $this->heartbeat(true)] as $response) {
                $response->assertStatus(503)->assertExactJson(['state' => 'unknown'])->assertDontSee('SQLSTATE');
                $this->assertTrue($response->headers->hasCacheControlDirective('private'));
                $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            }
        } finally {
            Schema::rename('presence_unavailable_fixture', 'work_presence');
        }
        $this->assertEquals($before, DB::table('work_tasks')->where('id', $task)->first());
        $this->assertDatabaseCount('work_presence', 0);
        $this->assertDatabaseCount('work_task_activity', 0);
        $this->assertDatabaseCount('work_task_transitions', 0);
    }

    public function test_manual_availability_is_personal_and_independent_of_connection_state(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 14:35:27', 'UTC');
        $this->travelTo($start);
        $owner = $this->staff(User::ROLE_EDITOR);
        $assignee = $this->staff(User::ROLE_VIEWER);
        $project = $this->project($owner);
        $task = $this->task($project, ['assignee_user_id' => $assignee->id]);
        $before = DB::table('work_tasks')->where('id', $task)->first();
        $settings = route('admin.work.presence.settings');
        $save = route('admin.work.presence.save');

        $this->actingAsWithMfa($owner);
        $this->patchJson($save, ['availability' => 'available'])->assertStatus(303)->assertRedirect($settings);
        $this->assertDatabaseHas('work_presence', ['user_id' => $owner->id, 'manual_availability' => 'available', 'checked_at' => null]);

        $this->actingAsInPortal($assignee);
        $page = $this->get($settings)->assertOk()->assertSee('data-work-presence-settings-form', false);
        $this->assertNull($page->viewData('availability'));
        $this->patchJson($save, ['availability' => 'Working hard'])->assertUnprocessable()->assertJsonValidationErrors('availability');
        $this->patchJson($save, ['availability' => 'busy', 'user_id' => $owner->id])->assertStatus(303)->assertRedirect($settings);
        $this->get($settings)->assertOk()->assertViewHas('availability', 'busy');
        $this->assertDatabaseHas('work_presence', ['user_id' => $owner->id, 'manual_availability' => 'available']);
        $this->assertDatabaseHas('work_presence', ['user_id' => $assignee->id, 'manual_availability' => 'busy', 'checked_at' => null]);

        $this->actingAsWithMfa($owner);
        $contacts = collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id');
        $this->assertSame($this->contact($assignee, 'unknown') + ['availability' => 'Busy'], $contacts[$assignee->id]);
        $this->assertSame($this->contact($owner, 'unknown') + ['availability' => 'Available'], $contacts[$owner->id]);

        $this->actingAsInPortal($assignee);
        $this->heartbeat(true)->assertOk();
        $this->travelTo($start->addSecond());
        $this->patchJson($save, ['availability' => 'away'])->assertStatus(303)->assertRedirect($settings);
        $this->assertDatabaseHas('work_presence', [
            'user_id' => $assignee->id, 'manual_availability' => 'away',
            'checked_at' => $start->toDateTimeString(), 'interacted_at' => $start->toDateTimeString(),
        ]);
        $this->actingAsWithMfa($owner);
        $contacts = collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id');
        $this->assertSame($this->contact($assignee, 'active_recently') + ['availability' => 'Away'], $contacts[$assignee->id]);

        $this->travelTo($start->addSeconds(120));
        $contacts = collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id');
        $this->assertSame($this->contact($assignee, 'offline') + ['availability' => 'Away'], $contacts[$assignee->id]);
        $this->actingAsInPortal($assignee);
        $this->patchJson($save, ['availability' => ''])->assertStatus(303)->assertRedirect($settings);
        $this->assertNull($this->get($settings)->assertOk()->viewData('availability'));
        $this->actingAsWithMfa($owner);
        $contacts = collect($this->contacts($project)->assertOk()->json('contacts'))->keyBy('id');
        $this->assertSame($this->contact($assignee, 'offline'), $contacts[$assignee->id]);
        $this->assertDatabaseHas('work_presence', ['user_id' => $owner->id, 'manual_availability' => 'available']);
        $this->assertDatabaseCount('work_presence', 2);
        $this->assertEquals($before, DB::table('work_tasks')->where('id', $task)->first());
        $this->assertDatabaseCount('work_task_activity', 0);
        $this->assertDatabaseCount('work_task_transitions', 0);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }

    private function project(User $owner, ?int $workspace = null): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_projects')->insert([
            'id' => $id, 'workspace_id' => $workspace ?? Workspace::defaultId(), 'owner_user_id' => $owner->id, 'created_by' => $owner->id,
            'title' => 'Presence project', 'submission_id' => Str::uuid()->toString(), 'request_hash' => hash('sha256', $id),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function task(string $project, array $values): string
    {
        $id = Str::uuid()->toString();
        DB::table('work_tasks')->insert(array_replace([
            'id' => $id, 'project_id' => $project, 'title' => 'Presence task', 'status' => 'in_progress', 'start_date' => '2026-12-15',
            'deadline_kind' => 'date', 'due_on' => '2026-12-20', 'submission_id' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', $id), 'created_at' => now(), 'updated_at' => now(),
        ], $values));

        return $id;
    }

    private function contacts(string $project): TestResponse
    {
        return $this->getJson(route('admin.work.presence.project', $project), ['Sec-Fetch-Mode' => 'cors']);
    }

    private function heartbeat(bool $interacted): TestResponse
    {
        return $this->postJson(route('admin.work.presence.heartbeat'), ['interacted' => $interacted], $this->csrf());
    }

    private function csrf(): array
    {
        return ['X-CSRF-TOKEN' => session()->token(), 'Sec-Fetch-Mode' => 'cors'];
    }

    private function contact(User $user, string $state): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'state' => $state];
    }
}
