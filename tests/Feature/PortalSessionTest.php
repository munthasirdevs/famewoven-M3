<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_status_is_passive_and_idle_expiry_blocks_portal_access(): void
    {
        $start = $this->freezeSecond();
        $client = User::factory()->create(['role' => 'client']);
        $this->signIn($client, 'client');

        $this->getJson('/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $start->timestamp + 1800)
            ->assertJsonPath('server_time', $start->timestamp)
            ->assertJsonPath('user_id', $client->getKey())
            ->assertJsonPath('csrf_token', session()->token());

        $this->travelTo($start->copy()->addSeconds(1799));
        $this->getJson('/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $start->timestamp + 1800)
            ->assertJsonPath('server_time', $start->timestamp + 1799);

        $this->travelTo($start->copy()->addSeconds(1800));
        $this->get('/client')->assertRedirect('/client/login');
        $this->assertGuest();
        $this->getJson('/auth/session')->assertUnauthorized()->assertJsonStructure(['sign_in']);
    }

    public function test_activity_renews_idle_expiry_up_to_the_absolute_limit(): void
    {
        $start = $this->freezeSecond();
        $client = User::factory()->create(['role' => 'client']);
        $this->signIn($client, 'client');
        $headers = ['X-CSRF-TOKEN' => session()->token()];

        for ($elapsed = 1700; $elapsed < 28800; $elapsed += 1700) {
            $this->travelTo($start->copy()->addSeconds($elapsed));
            $this->postJson('/auth/session/activity', [], $headers)->assertOk()
                ->assertJsonPath('expires_at', $start->timestamp + min($elapsed + 1800, 28800))
                ->assertJsonPath('server_time', $start->timestamp + $elapsed)
                ->assertJsonPath('user_id', $client->getKey())
                ->assertJsonPath('csrf_token', $headers['X-CSRF-TOKEN']);
        }

        $this->travelTo($start->copy()->addSeconds(28800));
        $this->postJson('/auth/session/activity', [], $headers)->assertUnauthorized()->assertJsonStructure(['sign_in']);
        $this->assertGuest();
    }

    public function test_privileged_session_expires_after_fifteen_idle_minutes(): void
    {
        $start = $this->freezeSecond();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($administrator)->getJson('/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $start->timestamp + 900);

        $this->travelTo($start->copy()->addSeconds(899));
        $this->get('/admin/dashboard')->assertOk();
        $this->getJson('/auth/session')->assertOk()->assertJsonPath('expires_at', $start->timestamp + 900);

        $this->travelTo($start->copy()->addSeconds(900));
        $this->getJson('/auth/session')->assertUnauthorized()->assertJsonStructure(['sign_in']);
        $this->assertGuest();
    }

    public function test_user_initiated_navigation_renews_the_privileged_idle_deadline(): void
    {
        $start = $this->freezeSecond();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($administrator);

        $this->travelTo($start->copy()->addSeconds(899));
        $this->get('/admin/dashboard', ['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-User' => '?1'])->assertOk();

        $this->travelTo($start->copy()->addSeconds(900));
        $this->getJson('/auth/session')->assertOk()->assertJsonPath('expires_at', $start->timestamp + 1799);

        $this->travelTo($start->copy()->addSeconds(1799));
        $this->getJson('/auth/session')->assertUnauthorized();
    }

    public function test_session_activity_requires_csrf_protection(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $this->signIn($client, 'client');
        $csrfToken = session()->token();

        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->postJson('/auth/session/activity')->assertStatus(419);
        $this->postJson('/auth/session/activity', [], ['X-CSRF-TOKEN' => $csrfToken])->assertOk();
    }

    public function test_sign_in_rotates_the_browser_session_and_sign_out_invalidates_it(): void
    {
        $this->useDatabaseSessions();
        $client = User::factory()->create(['role' => 'client']);
        $this->get('/client/login')->assertOk();
        $guestSession = session()->getId();
        $this->withCookie(config('session.cookie'), $guestSession);

        $memberSession = $this->signIn($client, 'client');
        $this->assertNotSame($guestSession, $memberSession);
        $this->assertDatabaseHas('sessions', ['id' => $memberSession, 'user_id' => $client->getKey()]);
        $this->getJson('/auth/session')->assertOk();

        $this->post('/client/logout')->assertRedirect('/client/login');
        $this->assertNotSame($memberSession, session()->getId());
        $this->assertDatabaseMissing('sessions', ['id' => $memberSession]);
        $this->useBrowser($memberSession)->getJson('/auth/session')->assertUnauthorized()->assertJsonStructure(['sign_in']);
    }

    public function test_https_sign_in_issues_a_secure_host_only_session_cookie(): void
    {
        config(['session.secure' => false]);
        $client = User::factory()->create(['role' => 'client']);

        $response = $this->post('https://localhost/client/login', ['email' => $client->email, 'password' => 'password']);
        $response->assertRedirect();
        $this->assertAuthenticatedAs($client);

        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($cookie->getDomain());
    }

    public function test_legacy_authenticated_session_without_a_portal_marker_must_sign_in_again(): void
    {
        $this->useDatabaseSessions();
        $client = User::factory()->create(['role' => 'client']);
        $this->useBrowser();

        $session = session()->driver();
        $session->start();
        $session->put($this->app['auth']->guard('web')->getName(), $client->getKey());
        $this->assertAuthenticatedAs($client);
        $session->save();

        $this->useBrowser($session->getId())->getJson('/client')
            ->assertUnauthorized()->assertJsonPath('sign_in', route('portal.client.login'));
        $this->assertGuest();
    }

    public function test_reactivating_staff_does_not_restore_their_previous_session(): void
    {
        $this->useDatabaseSessions();
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR]);
        $administrator = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $staffSession = $this->signIn($staff, 'admin');
        $directory = route('admin.users.index');
        $target = route('admin.users.update', $staff);

        $this->useBrowser()->actingAsWithMfa($administrator)->from($directory)
            ->patch($target, ['role' => User::ROLE_EDITOR, 'status' => 'suspended'])
            ->assertRedirect($directory)->assertSessionDoesntHaveErrors();
        $this->from($directory)->patch($target, ['role' => User::ROLE_EDITOR, 'status' => 'active'])
            ->assertRedirect($directory)->assertSessionDoesntHaveErrors();
        $this->assertTrue($staff->refresh()->isActive());

        $this->useBrowser($staffSession)->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    #[DataProvider('membershipChanges')]
    public function test_membership_changes_revoke_the_existing_session(string $change): void
    {
        $this->useDatabaseSessions();
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR]);
        $staff->grantWorkspaceRole('client');
        $administrator = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $staffSession = $this->signIn($staff, 'client');
        $directory = route('admin.users.index');

        $this->useBrowser()->actingAsWithMfa($administrator)->from($directory);
        $response = $change === 'replace'
            ? $this->patch(route('admin.users.update', $staff), ['role' => User::ROLE_VIEWER, 'status' => 'active'])
            : $this->delete(route('admin.users.destroy', $staff));
        $response->assertRedirect($directory)->assertSessionDoesntHaveErrors();
        $this->assertTrue($staff->refresh()->hasRole('client'));

        $this->useBrowser($staffSession)->get('/client')->assertRedirect('/client/login');
        $this->assertGuest();
    }

    public static function membershipChanges(): array
    {
        return ['replace staff role' => ['replace'], 'remove staff role' => ['remove']];
    }

    public function test_password_change_revokes_another_browser_session(): void
    {
        $this->useDatabaseSessions();
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR]);
        $firstSession = $this->signIn($staff, 'admin');
        $this->useBrowser();
        $this->assertNotSame($firstSession, $this->signIn($staff, 'admin'));

        $profile = route('admin.profile');
        $this->from($profile)->patch(route('admin.profile.password'), [
            'current_password' => 'password',
            'password' => 'A replacement password for this acceptance test',
            'password_confirmation' => 'A replacement password for this acceptance test',
        ])->assertRedirect($profile)->assertSessionDoesntHaveErrors();

        $this->useBrowser($firstSession)->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    private function signIn(User $user, string $portal): string
    {
        $this->post("/{$portal}/login", ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($portal === 'admin' ? '/admin/dashboard' : "/{$portal}");
        $sessionId = session()->getId();
        $this->withCredentials()->withCookie(config('session.cookie'), $sessionId);

        return $sessionId;
    }

    private function useDatabaseSessions(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
    }

    private function useBrowser(?string $sessionId = null): static
    {
        $this->app['auth']->forgetGuards();
        session()->flush();
        session()->setId($sessionId);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }
}
