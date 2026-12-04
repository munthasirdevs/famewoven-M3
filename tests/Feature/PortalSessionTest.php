<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalSessionTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('portalRoles')]
    public function test_standard_session_ends_seven_days_after_sign_in(string $portal, string $role): void
    {
        $this->useDatabaseSessions();
        $start = $this->freezeSecond();
        $user = User::factory()->create(['role' => $role]);
        $sessionId = $this->signIn($user, $portal);
        $deadline = $start->copy()->addDays(7);

        $this->getJson('/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $deadline->timestamp)
            ->assertJsonPath('server_time', $start->timestamp)
            ->assertJsonPath('user_id', $user->getKey())
            ->assertJsonPath('csrf_token', session()->token());

        $this->travelTo($deadline->copy()->subSecond());
        $this->useBrowser($sessionId)->getJson('/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $deadline->timestamp);

        $this->travelTo($deadline);
        $home = $portal === 'admin' ? '/admin/dashboard' : "/{$portal}";
        $this->useBrowser($sessionId)->get($home)->assertRedirect("/{$portal}/login");
        $this->assertGuest();
        $this->getJson('/auth/session')->assertUnauthorized()->assertJsonStructure(['sign_in']);
    }

    public static function portalRoles(): array
    {
        return [
            ['admin', User::ROLE_SUPER_ADMIN], ['admin', User::ROLE_ADMIN],
            ['admin', User::ROLE_EDITOR], ['admin', User::ROLE_VIEWER],
            ['client', 'client'], ['partner', 'business_partner'], ['influencer', 'influencer'],
        ];
    }

    public function test_interaction_records_activity_without_extending_the_session(): void
    {
        $start = $this->freezeSecond();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->signIn($administrator, 'admin');
        $record = DB::table('portal_session_records')->where('id', session('portal_session.record_id'));
        $deadline = $start->copy()->addDays(7)->timestamp;

        $this->travelTo($start->copy()->addDay());
        $this->getJson('/auth/session')->assertOk()->assertJsonPath('expires_at', $deadline);
        $this->assertEquals($start->timestamp, $record->value('last_activity_at'));

        $this->get('/admin/dashboard', ['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-User' => '?1'])->assertOk();
        $this->assertEquals(now()->timestamp, $record->value('last_activity_at'));

        $this->travelTo($start->copy()->addDays(2));
        $this->postJson('/auth/session/activity', [], ['X-CSRF-TOKEN' => session()->token()])->assertOk()
            ->assertJsonPath('expires_at', $deadline);
        $this->assertEquals(now()->timestamp, $record->value('last_activity_at'));
    }

    public function test_remember_me_restores_access_without_a_session_cookie_until_day_thirty(): void
    {
        $this->useDatabaseSessions();
        $start = $this->freezeSecond();
        $client = User::factory()->create(['role' => 'client']);
        $remember = config('session.cookie').'-remember';
        $response = $this->post('https://localhost/client/login', [
            'email' => $client->email, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('https://localhost/client');
        $cookie = $response->getCookie($remember, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame($start->copy()->addDays(30)->timestamp, $cookie->getExpiresTime());

        $this->travelTo($start->copy()->addDays(29));
        $this->useBrowser()->withUnencryptedCookie($remember, $cookie->getValue())
            ->get('https://localhost/client')->assertOk()->assertCookieMissing($remember);
        $this->withCookie(config('session.cookie'), session()->getId())->getJson('https://localhost/auth/session')->assertOk()
            ->assertJsonPath('expires_at', $start->copy()->addDays(30)->timestamp);

        $this->travelTo($start->copy()->addDays(30));
        $this->useBrowser()->withUnencryptedCookie($remember, $cookie->getValue())
            ->get('https://localhost/client')->assertRedirect('https://localhost/client/login');
        $this->assertGuest();
    }

    #[DataProvider('rememberedAccountChanges')]
    public function test_account_changes_revoke_a_remembered_sign_in(string $change): void
    {
        $this->useDatabaseSessions();
        $client = User::factory()->create(['role' => 'client']);
        $remember = config('session.cookie').'-remember';
        $cookie = $this->post('/client/login', [
            'email' => $client->email, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/client')->getCookie($remember, false);
        $this->assertNotNull($cookie);

        match ($change) {
            'password' => $client->update(['password' => 'some different account password']),
            'status' => $client->update(['status' => 'suspended']),
            'role' => $client->memberships()->delete(),
        };

        $this->useBrowser()->withUnencryptedCookie($remember, $cookie->getValue())
            ->get('/client')->assertRedirect('/client/login')->assertCookieExpired($remember);
        $this->assertGuest();
    }

    public static function rememberedAccountChanges(): array
    {
        return [['password'], ['status'], ['role']];
    }

    public function test_multiple_devices_can_only_be_signed_in_from_one_ip_at_a_time(): void
    {
        $this->useDatabaseSessions();
        config(['security.single_device_login' => false]);
        $client = User::factory()->create(['role' => 'client']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
        $first = $this->signIn($client, 'client');
        $second = $this->useBrowser()->signIn($client, 'client');

        $this->useBrowser($first)->get('/client')->assertOk();
        $this->useBrowser($second)->get('/client')->assertOk();

        $this->useBrowser()->withServerVariables(['REMOTE_ADDR' => '203.0.113.11']);
        $newIp = $this->signIn($client, 'client');
        $this->useBrowser($newIp)->get('/client')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
        $this->useBrowser($first)->get('/client')->assertRedirect('/client/login');
        $this->useBrowser($second)->get('/client')->assertRedirect('/client/login');
    }

    public function test_remember_me_cannot_switch_portals_or_ips_and_is_revoked_on_logout(): void
    {
        $this->useDatabaseSessions();
        $client = User::factory()->create(['role' => 'client']);
        $client->grantWorkspaceRole('business_partner');
        $remember = config('session.cookie').'-remember';
        $cookie = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/client/login', ['email' => $client->email, 'password' => 'password', 'remember' => '1'])
            ->assertRedirect('/client')->getCookie($remember, false);
        $this->assertNotNull($cookie);

        $this->useBrowser()->withUnencryptedCookie($remember, $cookie->getValue())
            ->get('/partner')->assertRedirect('/partner/login');
        $this->assertGuest();

        $this->useBrowser()->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->get('/client')->assertRedirect('/client/login')->assertCookieExpired($remember);
        $this->assertGuest();

        $this->useBrowser()->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->get('/client')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId())
            ->post('/client/logout')->assertRedirect('/client/login')->assertCookieExpired($remember);

        $this->useBrowser()->get('/client')->assertRedirect('/client/login');
        $this->assertGuest();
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
        $this->app['cookie']->flushQueuedCookies();
        session()->flush();
        session()->setId($sessionId);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }
}
