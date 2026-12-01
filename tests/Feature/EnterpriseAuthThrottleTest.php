<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\MultiFactorSetupCode;
use App\Services\MultiFactorSetupCodes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EnterpriseAuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Example client password for throttling tests';

    private const INCORRECT_PASSWORD = 'An intentionally incorrect password';

    public function test_all_portals_share_exact_five_and_ten_minute_password_blocks(): void
    {
        $this->travelTo(now()->startOfSecond());
        $client = $this->client();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.21']);

        $firstViolation = $this->triggerPairViolation($client->email);
        $this->assertRestricted($client->email, 300);
        $this->travelTo($firstViolation->addSeconds(299));
        $this->assertRestricted($client->email, 1);
        for ($retry = 0; $retry < 5; $retry++) {
            $this->submitPassword($client->email)->assertStatus(429)->assertHeader('Retry-After', '1');
        }
        $this->assertGuest();

        $this->travelTo($firstViolation->addSeconds(300));
        $this->failPassword($client->email);
        $this->submitPassword($client->email, self::PASSWORD)->assertRedirect('/client');
        $this->assertAuthenticatedAs($client);
        $this->post('/client/logout')->assertRedirect('/client/login');

        $this->travel(1)->seconds();
        $secondViolation = $this->triggerPairViolation($client->email);
        $this->assertRestricted($client->email, 600);
        $this->travelTo($secondViolation->addSeconds(599));
        $this->assertRestricted($client->email, 1);
        $this->assertRestricted($client->email, 1);
        $this->assertGuest();

        $this->travelTo($secondViolation->addSeconds(600));
        $this->submitPassword($client->email, self::PASSWORD)->assertRedirect('/client');
        $this->assertAuthenticatedAs($client);
    }

    public function test_one_origin_is_throttled_on_the_thirty_first_attempt_across_accounts_and_portals(): void
    {
        $this->travelTo(now()->startOfSecond());
        $client = $this->client();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.22']);
        $portals = ['admin', 'influencer', 'partner', 'client'];

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->failPassword("other-account-{$attempt}@example.test", $portals[$attempt % count($portals)]);
        }

        $blocked = $this->submitPassword($client->email, self::PASSWORD)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        $this->assertGuest();
    }

    public function test_rotating_browser_sessions_and_portals_does_not_reset_the_account_origin_limit(): void
    {
        $this->freezeSecond();
        config([
            'session.driver' => 'database',
            'session.connection' => null,
            'auth_throttle.password_short_delay' => 1,
        ]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.24']);
        $client = $this->client();
        $sessions = [];

        foreach (['admin', 'influencer', 'partner', 'client', 'admin'] as $attempt => $portal) {
            if ($attempt >= 3) {
                $this->travel(1)->seconds();
            }

            $session = $this->openDistinctBrowser($portal, 'ThrottleFixtureBrowser/'.($attempt + 1));
            $sessions[] = $session;
            $this->failPassword($client->email, $portal)->assertCookie(config('session.cookie'), $session);
        }

        $blockedAt = now()->toImmutable();
        $sixthBrowser = $this->openDistinctBrowser('client', 'ThrottleFixtureBrowser/6');
        $this->assertCount(6, array_unique([...$sessions, $sixthBrowser]));
        $this->assertRestricted($client->email, 300)->assertCookie(config('session.cookie'), $sixthBrowser);
        $this->assertGuest();

        $this->travelTo($blockedAt->addSeconds(299));
        $this->assertRestricted($client->email, 1);
        $this->travelTo($blockedAt->addSeconds(300));
        $this->submitPassword($client->email, self::PASSWORD)->assertRedirect('/client');
        $this->assertAuthenticatedAs($client);
    }

    public function test_twenty_distributed_failures_restrict_password_sign_in_without_disabling_the_account(): void
    {
        $this->travelTo(now()->startOfSecond());
        config(['session.driver' => 'database', 'session.connection' => null]);
        $client = $this->client();
        $establishedOrigin = '198.51.100.100';
        $this->withServerVariables(['REMOTE_ADDR' => $establishedOrigin]);
        $this->submitPassword($client->email, self::PASSWORD)->assertRedirect('/client');
        $this->assertAuthenticatedAs($client);
        $establishedSession = session()->getId();
        $this->clearResolvedBrowserSession();

        for ($origin = 1; $origin <= 20; $origin++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$origin}"]);
            $this->submitPassword($client->email)->assertRedirect('/client/login');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.21']);
        $this->assertRestricted($client->email, 300);
        $this->assertGuest();
        $this->assertTrue($client->refresh()->isActive());

        $this->clearResolvedBrowserSession();
        $this->withCookie(config('session.cookie'), $establishedSession)
            ->withServerVariables(['REMOTE_ADDR' => $establishedOrigin])->get('/client')->assertOk();
        $this->assertAuthenticatedAs($client);
        $this->post('/client/logout')->assertRedirect('/client/login');

        $this->travel(300)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.22']);
        $this->submitPassword($client->email, self::PASSWORD)->assertRedirect('/client');
        $this->assertAuthenticatedAs($client);
    }

    public function test_existing_and_unknown_identifiers_have_equivalent_public_throttle_responses(): void
    {
        $this->travelTo(now()->startOfSecond());
        $existing = $this->client()->email;
        $unknown = 'unknown-address@example.test';
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.23']);

        for ($failure = 0; $failure < 5; $failure++) {
            if ($failure >= 3) {
                $this->travel(1)->seconds();
            }

            $knownFailure = $this->failPassword($existing);
            $knownMessage = session('errors')->first('email');
            $unknownFailure = $this->failPassword($unknown);

            $this->assertSame($knownMessage, session('errors')->first('email'));
            $this->assertSame($knownFailure->headers->get('Retry-After'), $unknownFailure->headers->get('Retry-After'));
        }

        $knownBlock = $this->assertRestricted($existing, 300);
        $unknownBlock = $this->assertRestricted($unknown, 300);
        $this->assertSame($knownBlock->getContent(), $unknownBlock->getContent());
        $knownBlock->assertDontSee($existing)->assertDontSee($unknown);
        $this->assertGuest();
    }

    public function test_a_throttling_store_failure_blocks_sign_in_even_with_a_valid_password(): void
    {
        $client = $this->client();
        Schema::drop('auth_throttle_buckets');

        $this->submitPassword($client->email, self::PASSWORD)
            ->assertStatus(503)->assertHeader('Retry-After', '60');

        $this->assertGuest();
        $this->assertNull($client->refresh()->last_login_at);
    }

    public function test_five_wrong_mfa_setup_codes_invalidate_the_original_challenge(): void
    {
        $this->travelTo(now()->startOfSecond());
        $administrator = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'password' => self::PASSWORD,
        ]);
        $this->submitPassword($administrator->email, self::PASSWORD, 'admin')->assertRedirect(route('mfa.show'));
        $code = app(MultiFactorSetupCodes::class)->issueOperatorCode($administrator);
        $incorrectCode = $code === '00000000' ? '11111111' : '00000000';
        $verification = route('mfa.setup.verify');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($verification, ['setup_code' => $incorrectCode])
                ->assertStatus(422)->assertJsonValidationErrors('setup_code');
        }

        $this->postJson($verification, ['setup_code' => $code])
            ->assertStatus(422)->assertJsonValidationErrors('setup_code')
            ->assertSessionMissing('mfa.pending.setup_verified');
        $this->assertGuest();
    }

    public function test_an_emailed_setup_code_cannot_move_to_a_new_password_flow(): void
    {
        Notification::fake();
        $administrator = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'password' => self::PASSWORD,
        ]);
        $this->submitPassword($administrator->email, self::PASSWORD, 'admin')->assertRedirect(route('mfa.show'));
        $this->post(route('mfa.email'))->assertRedirect(route('mfa.show'));
        $code = null;
        Notification::assertSentOnDemand(MultiFactorSetupCode::class, function (MultiFactorSetupCode $notice) use (&$code): bool {
            $code = $notice->code;

            return true;
        });

        $this->submitPassword($administrator->email, self::PASSWORD, 'admin')->assertRedirect(route('mfa.show'));
        $this->postJson(route('mfa.setup.verify'), ['setup_code' => $code])
            ->assertStatus(422)->assertJsonValidationErrors('setup_code');
        $this->assertGuest();
    }

    private function triggerPairViolation(string $email): CarbonImmutable
    {
        foreach (['admin', 'influencer', 'partner'] as $portal) {
            $this->failPassword($email, $portal);
        }

        $this->assertRestricted($email, 1);
        $this->travel(1)->seconds();
        $this->failPassword($email, 'client');
        $this->travel(1)->seconds();
        $this->failPassword($email, 'admin');

        return now()->toImmutable();
    }

    private function client(): User
    {
        return User::factory()->create(['role' => 'client', 'status' => 'active', 'password' => self::PASSWORD]);
    }

    private function clearResolvedBrowserSession(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
    }

    private function openDistinctBrowser(string $portal, string $userAgent): string
    {
        $this->clearResolvedBrowserSession();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetInstance('redirect');
        $session = Str::random(40);
        $this->withCredentials()->withCookie(config('session.cookie'), $session)
            ->withHeader('User-Agent', $userAgent)
            ->get("/{$portal}/login")
            ->assertOk()->assertCookie(config('session.cookie'), $session);
        $this->assertDatabaseHas('sessions', ['id' => $session, 'user_agent' => $userAgent, 'ip_address' => '192.0.2.24']);

        return $session;
    }

    private function failPassword(string $email, string $portal = 'client'): TestResponse
    {
        return $this->submitPassword($email, portal: $portal)
            ->assertRedirect("/{$portal}/login")->assertSessionHasErrors('email');
    }

    private function assertRestricted(string $email, int $seconds): TestResponse
    {
        return $this->postJson('/client/login', ['email' => $email, 'password' => self::PASSWORD])
            ->assertStatus(429)->assertHeader('Retry-After', (string) $seconds);
    }

    private function submitPassword(string $email, string $password = self::INCORRECT_PASSWORD, string $portal = 'client'): TestResponse
    {
        return $this->post("/{$portal}/login", ['email' => $email, 'password' => $password]);
    }
}
