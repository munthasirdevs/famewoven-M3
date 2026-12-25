<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = '192.0.2.51';

    private const FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:123.0) Gecko/20100101 Firefox/123.0 AccountSecurityFixture';

    private const CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36';

    private const SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 Version/17.4 Mobile/15E148 Safari/604.1';

    private const EDGE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36 Edg/130.0.0.0';

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database', 'session.connection' => null]);
    }

    #[DataProvider('portals')]
    public function test_each_portal_has_a_protected_account_security_page(Portal $portal, string $role): void
    {
        $security = route($portal->routeName('security'));
        $this->get($security)->assertRedirect(route($portal->routeName('login')));

        $member = User::factory()->create(['role' => $role]);
        $this->signIn($member, $portal);

        $this->get($security)->assertOk()->assertSee('Account security')->assertSee('This device');
    }

    public static function portals(): array
    {
        return [
            'admin' => [Portal::Admin, User::ROLE_VIEWER],
            'client' => [Portal::Client, 'client'],
            'partner' => [Portal::Partner, 'business_partner'],
            'influencer' => [Portal::Influencer, 'influencer'],
        ];
    }

    public function test_security_lists_only_the_owners_active_browser_sessions_and_approximate_details(): void
    {
        // Keep the expired session row so the page itself must filter it out.
        config(['security.single_device_login' => false, 'session.lottery' => [0, 100]]);
        $start = $this->freezeSecond();
        $member = User::factory()->create(['role' => 'client']);
        $anotherMember = User::factory()->create(['role' => 'client']);
        $expired = $this->signIn($member, Portal::Client, self::SAFARI);

        $this->travelTo($start->copy()->addDays(7));
        $current = $this->signIn($member, Portal::Client);
        $active = $this->signIn($member, Portal::Client, self::CHROME);
        $missingRecord = $this->signIn($member, Portal::Client, self::EDGE);
        $foreign = $this->signIn($anotherMember, Portal::Client, self::EDGE);
        DB::table('portal_session_records')->where('id', $missingRecord['record'])->delete();
        $this->assertDatabaseHas('sessions', ['id' => $expired['cookie'], 'user_id' => $member->getKey()]);
        $this->assertDatabaseHas('sessions', ['id' => $missingRecord['cookie'], 'user_id' => $member->getKey()]);

        $response = $this->useBrowser($current['cookie'])->get('/client/security')->assertOk()
            ->assertSee('data-current-session', false)
            ->assertSee('This device')
            ->assertSee('Last active')
            ->assertSee('Firefox')
            ->assertSee('Linux')
            ->assertSee('Chrome')
            ->assertSee('Android')
            ->assertSee('/client/security/sessions/'.$active['record'])
            ->assertDontSee('/client/security/sessions/'.$current['record'])
            ->assertDontSee('/client/security/sessions/'.$expired['record'])
            ->assertDontSee('/client/security/sessions/'.$missingRecord['record'])
            ->assertDontSee('/client/security/sessions/'.$foreign['record'])
            ->assertDontSee('Safari')
            ->assertDontSee('Edge');

        foreach ([self::SOURCE, self::FIREFOX, self::CHROME, $current['cookie'], $active['cookie']] as $privateValue) {
            $response->assertDontSee($privateValue);
        }

        $this->useBrowser($expired['cookie'])->get('/client')->assertRedirect('/client/login');
        $this->useBrowser($missingRecord['cookie'])->get('/client')->assertRedirect('/client/login');
    }

    public function test_passive_security_and_status_requests_do_not_update_last_activity(): void
    {
        $start = $this->freezeSecond();
        $member = User::factory()->create(['role' => 'client']);
        $current = $this->signIn($member, Portal::Client);
        $record = DB::table('portal_session_records')->where('id', $current['record']);
        $this->assertSame($start->timestamp, $record->value('last_activity_at'));

        $this->travelTo($start->copy()->addSeconds(60));
        $this->get('/client/security')->assertOk();
        $this->getJson('/auth/session')->assertOk()->assertJsonPath('expires_at', $start->copy()->addDays(7)->timestamp);
        $this->assertSame($start->timestamp, $record->value('last_activity_at'));

        $this->postJson('/auth/session/activity', [], ['X-CSRF-TOKEN' => session()->token()])->assertOk();
        $this->assertSame($start->timestamp + 60, $record->value('last_activity_at'));
    }

    public function test_ending_other_sessions_is_owner_scoped_and_revokes_only_the_selected_browser(): void
    {
        config(['security.single_device_login' => false]);
        $member = User::factory()->create(['role' => 'client']);
        $anotherMember = User::factory()->create(['role' => 'client']);
        $current = $this->signIn($member, Portal::Client);
        $target = $this->signIn($member, Portal::Client, self::CHROME);
        $foreign = $this->signIn($anotherMember, Portal::Client, self::EDGE);
        $missing = $this->signIn($member, Portal::Client, self::SAFARI);
        DB::table('portal_session_records')->where('id', $missing['record'])->delete();
        $this->useBrowser($current['cookie']);

        foreach ([$foreign['record'], $missing['record'], $current['record']] as $unavailable) {
            $this->post('/client/security/sessions/'.$unavailable)->assertNotFound();
        }

        $path = '/client/security/sessions/'.$target['record'];
        $this->from('/client/security')->post($path)->assertRedirect('/client/security');
        $this->get('/client/security')->assertOk()->assertSee('This device')->assertDontSee($path);

        $this->useBrowser($target['cookie'])->get('/client')->assertRedirect('/client/login');
        $this->useBrowser($current['cookie'])->get('/client')->assertOk();
        $this->useBrowser($foreign['cookie'])->get('/client')->assertOk();
    }

    public function test_ending_all_sessions_signs_out_the_account_across_portals_and_allows_a_new_sign_in(): void
    {
        config(['security.single_device_login' => false]);
        $member = User::factory()->create(['role' => 'client']);
        $member->grantWorkspaceRole('business_partner');
        $anotherMember = User::factory()->create(['role' => 'client']);
        $client = $this->signIn($member, Portal::Client);
        $partner = $this->signIn($member, Portal::Partner);
        $foreign = $this->signIn($anotherMember, Portal::Client, self::EDGE);

        $this->useBrowser($partner['cookie'])->post('/partner/security/sessions/end-all')->assertRedirect('/partner/login');
        $this->assertGuest();
        $this->useBrowser($client['cookie'])->get('/client')->assertRedirect('/client/login');
        $this->useBrowser($partner['cookie'])->get('/partner')->assertRedirect('/partner/login');
        $this->useBrowser($foreign['cookie'])->get('/client')->assertOk();

        $new = $this->signIn($member, Portal::Partner);
        $this->assertNotSame($partner['record'], $new['record']);
        $this->assertNotSame($partner['cookie'], $new['cookie']);
        $this->get('/partner/security')->assertOk()->assertSee('This device');
    }

    public function test_pre_inventory_session_requires_fresh_sign_in_before_access(): void
    {
        $member = User::factory()->create(['role' => 'client']);
        $old = $this->signIn($member, Portal::Client);
        $session = session()->driver();
        $session->start();
        $session->forget('portal_session.record_id');
        $session->put('portal_session.last_activity_at', $session->get('portal_session.issued_at'));
        $session->save();
        DB::table('portal_session_records')->where('id', $old['record'])->delete();
        $this->assertDatabaseHas('sessions', ['id' => $old['cookie'], 'user_id' => $member->getKey()]);

        $this->useBrowser($old['cookie'])->get('/client/security')->assertRedirect('/client/login');
        $this->assertGuest();

        $new = $this->signIn($member, Portal::Client);
        $this->assertNotSame($old['record'], $new['record']);
        $this->get('/client/security')->assertOk()->assertSee('This device');
    }

    /** @return array{cookie: string, record: string} */
    private function signIn(User $user, Portal $portal, string $userAgent = self::FIREFOX): array
    {
        $this->useBrowser()->withServerVariables(['REMOTE_ADDR' => self::SOURCE]);
        $this->post(route($portal->routeName('login.submit')), ['email' => $user->email, 'password' => 'password'], ['User-Agent' => $userAgent])
            ->assertRedirect(route($portal->homeRoute()));
        $cookie = session()->getId();
        $record = session()->get('portal_session.record_id');
        $this->assertIsString($record);
        $this->assertNotEmpty($record);
        $this->assertNotSame($cookie, $record);
        $this->assertDatabaseHas('sessions', ['id' => $cookie, 'user_id' => $user->getKey()]);
        $this->assertDatabaseHas('portal_session_records', ['id' => $record, 'user_id' => $user->getKey()]);
        $this->withCredentials()->withCookie(config('session.cookie'), $cookie);

        return ['cookie' => $cookie, 'record' => $record];
    }

    private function useBrowser(?string $sessionId = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($sessionId);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }
}
