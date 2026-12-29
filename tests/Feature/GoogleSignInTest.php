<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Notifications\SecurityMethodChanged;
use App\Services\MultiFactorRecoveryCodes;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\NativeClock;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    private const SUBJECT = 'test-google-subject';

    private const CLIENT = 'client.apps.googleusercontent.com';

    private const CODE = 'single-use-test-code';

    private const EMAIL = 'linked@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\GodSettingPolicy::updateOrCreate(['policy_key' => 'page_availability'], [
            'category' => 'availability', 'value' => '{"google_sign_in":true}', 'version' => 1,
        ]);
        Http::preventStrayRequests();
        Notification::fake();
        config([
            'services.google.enabled' => true,
            'services.google.client_id' => self::CLIENT,
            'services.google.client_secret' => 'fake-client-secret',
            'services.google.redirect' => rtrim(config('app.url'), '/').'/auth/google/callback',
        ]);
    }

    private function identity(): string
    {
        return hash('sha256', "https://accounts.google.com\0".self::SUBJECT);
    }

    private function account(string $role = 'client'): User
    {
        return User::factory()->create(['email' => self::EMAIL, 'role' => $role, 'status' => 'active']);
    }

    private function start(string $portal = 'client'): array
    {
        $url = $this->get('/auth/google/'.$portal.'/redirect')->assertRedirect()->headers->get('Location');

        return $this->parameters($url);
    }

    private function parameters(string $url): array
    {
        $this->assertSame('accounts.google.com', parse_url($url, PHP_URL_HOST));
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->assertSame('openid email', $params['scope']);
        $this->assertSame('en', $params['hl']);
        $this->assertSame(config('services.google.redirect'), $params['redirect_uri']);
        $this->assertArrayNotHasKey('client_secret', $params);
        $this->assertArrayNotHasKey('code_verifier', $params);
        $this->withCookie(config('session.cookie'), session()->getId());

        return $params;
    }

    private function provider(array $flow, array $override = [], bool $wrongSignature = false): void
    {
        $parameters = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $config = 'C:/php82/extras/ssl/openssl.cnf';
        if (is_file($config)) {
            $parameters['config'] = $config;
        }
        $key = openssl_pkey_new($parameters);
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $token = JWT::encode($override + [
            'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'sub' => self::SUBJECT,
            'iat' => time() - 10, 'exp' => time() + 300, 'nonce' => $flow['nonce'],
            'email_verified' => true, 'email' => self::EMAIL,
        ], $wrongSignature ? openssl_pkey_new($parameters) : $key, 'RS256', 'test-key');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['id_token' => $token]),
            'https://www.googleapis.com/oauth2/v3/certs' => Http::response(['keys' => [[
                'kid' => 'test-key', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig',
                'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
            ]]]),
        ]);
    }

    private function returnFromGoogle(array $flow)
    {
        return $this->get('/auth/google/callback?state='.$flow['state'].'&code='.self::CODE);
    }

    public function test_google_is_hidden_when_disabled_or_incomplete_and_password_login_works(): void
    {
        $account = $this->account();
        config(['services.google.enabled' => false]);
        $this->get('/client/login')->assertOk()->assertDontSee('Sign in with Google');
        $this->get('/auth/google/client/redirect')->assertNotFound();
        config(['services.google.enabled' => true, 'services.google.client_secret' => null]);
        $this->get('/client/login')->assertDontSee('Sign in with Google');
        $this->post('/client/login', ['email' => $account->email, 'password' => 'password'])->assertRedirect('/client');
        $this->assertAuthenticatedAs($account);
        Http::assertNothingSent();
    }

    public function test_link_requires_password_and_cannot_be_replayed_or_used_after_unlink(): void
    {
        $account = $this->account();
        $this->actingAsInPortal($account, Portal::Client);
        $this->get('/client/security')->assertOk()->assertSee('Link Google');
        $this->post('/client/security/methods', ['operation' => 'link', 'password' => 'incorrect'])
            ->assertSessionHasErrors('password');
        $start = $this->post('/client/security/methods', ['operation' => 'link', 'password' => 'password'])
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $flow = $this->parameters($start->viewData('url'));
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect('/client/security')->assertSessionHas('success');
        $this->assertSame($this->identity(), $account->refresh()->google_subject_hash);
        Notification::assertSentTo($account, SecurityMethodChanged::class);
        $this->assertArrayNotHasKey('google_subject_hash', $account->toArray());
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->returnFromGoogle($flow)->assertStatus(419);
        $this->post('/client/security/methods', ['operation' => 'unlink', 'password' => 'password'])
            ->assertRedirect('/client/security');
        $this->assertNull($account->refresh()->google_subject_hash);
        $this->post('/client/logout')->assertRedirect();
        $this->post('/client/login', ['email' => self::EMAIL, 'password' => 'password'])->assertRedirect('/client');
    }

    public static function portals(): array
    {
        return [['admin', 'viewer', '/admin/dashboard'], ['client', 'client', '/client'],
            ['influencer', 'influencer', '/influencer'], ['partner', 'business_partner', '/partner']];
    }

    #[DataProvider('portals')]
    public function test_linked_account_uses_existing_portal_and_rotates_session(string $portal, string $role, string $home): void
    {
        $user = $this->account($role);
        $user->forceFill(['google_subject_hash' => $this->identity()])->save();
        $this->get('/'.$portal.'/login')->assertOk()->assertSee('Sign in with Google')->assertSee('name="password"', false);
        $flow = $this->start($portal);
        $old = session()->getId();
        $this->provider($flow, ['email' => 'updated@example.test']);
        $this->returnFromGoogle($flow)->assertRedirect($home)->assertSessionMissing('google')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($old, session()->getId());
        $this->assertSame($portal, session('portal_session.portal'));
        $this->assertStringNotContainsString(self::CODE, serialize(session()->all()));
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['code'] === self::CODE
            && $request['redirect_uri'] === $flow['redirect_uri']
            && JWT::urlsafeB64Encode(hash('sha256', $request['code_verifier'], true)) === $flow['code_challenge']);
        $this->assertStringNotContainsString(self::CODE, json_encode(DB::table('activity_logs')->get()));
    }

    public static function certificateBundles(): array
    {
        return [
            'system trust' => [null, true],
            'cannot disable verification' => [false, true],
            'custom CA file' => ['test-ca.pem', 'test-ca.pem'],
        ];
    }

    #[DataProvider('certificateBundles')]
    public function test_google_verifies_tls_for_both_token_and_signing_key_requests(bool|string|null $bundle, bool|string $expected): void
    {
        config(['services.google.ca_bundle' => $bundle]);
        $flow = $this->start();
        $verification = [];
        Http::fake(function ($request, $options) use (&$verification) {
            $verification[$request->url()] = $options['verify'] ?? null;
        });
        $this->provider($flow);
        $this->returnFromGoogle($flow);

        $this->assertSame([
            'https://oauth2.googleapis.com/token' => $expected,
            'https://www.googleapis.com/oauth2/v3/certs' => $expected,
        ], $verification);
    }

    public function test_email_match_does_not_link_or_provision_an_account(): void
    {
        $account = $this->account();
        $flow = $this->start();
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect('/client/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull($account->refresh()->google_subject_hash);
        $this->assertDatabaseCount('users', 1);
        $this->returnFromGoogle($flow)->assertStatus(419);
        Http::assertSentCount(2);
    }

    public function test_distinct_tabs_cancellation_and_bad_or_expired_state_never_exchange_a_code(): void
    {
        $first = $this->start();
        $second = $this->start('partner');
        foreach (['nonce', 'state', 'code_challenge'] as $key) {
            $this->assertNotSame($first[$key], $second[$key]);
        }
        $this->returnFromGoogle(['state' => str_repeat('a', 64)])->assertStatus(419);
        $this->get('/auth/google/callback?error=access_denied&state='.$first['state'])->assertRedirect('/client/login');
        $this->returnFromGoogle($first)->assertStatus(419);
        $this->travel(6)->minutes();
        $this->returnFromGoogle($second)->assertRedirect('/partner/login')->assertSessionHas('error');
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_google_cannot_skip_local_mfa_and_disable_cancels_pending_google_login(): void
    {
        $user = $this->account(User::ROLE_ADMIN);
        $user->forceFill(['google_subject_hash' => $this->identity()])->save();
        $user->securityMethods()->create(['credential_id' => 'fixture', 'public_key' => 'fixture'])
            ->forceFill(['credential_record' => ['test' => true], 'verified_at' => now()])->save();
        $code = app(MultiFactorRecoveryCodes::class)->issue($user)[0];
        $flow = $this->start('admin');
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect(route('mfa.show'))->assertSessionHas('mfa.pending.provider', 'google');
        $this->assertGuest();
        config(['services.google.enabled' => false]);
        $this->post('/auth/mfa/recovery', ['recovery_code' => $code])->assertStatus(419);
        $this->assertGuest();
    }

    public function test_google_and_authenticator_complete_sign_in_only_after_a_valid_second_factor(): void
    {
        $user = $this->account();
        $otp = TOTP::generate(new NativeClock);
        $user->forceFill([
            'google_subject_hash' => $this->identity(),
            'authenticator_secret' => $otp->getSecret(),
            'authenticator_last_step' => 0,
        ])->save();
        $flow = $this->start();
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect('/auth/mfa');
        $this->assertGuest();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/auth/mfa/authenticator', ['otp' => $otp->at(now()->timestamp)])->assertRedirect('/client');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('portal_session_records', ['user_id' => $user->id, 'mfa_verified' => true]);
        $this->assertSame('google', json_decode(DB::table('activity_logs')->where('event', 'auth.login')->value('properties'), true)['provider']);
    }

    public static function accessRestrictions(): array
    {
        return [
            'unapproved portal' => ['client', 'partner', []],
            'inactive account' => ['client', 'client', ['status' => 'suspended']],
            'wrong network' => ['client', 'client', ['allowed_login_ip' => '192.0.2.10']],
            'privileged without a factor' => [User::ROLE_ADMIN, 'admin', []],
        ];
    }

    #[DataProvider('accessRestrictions')]
    public function test_google_respects_local_access_restrictions(string $role, string $portal, array $attributes): void
    {
        $user = $this->account($role);
        $user->forceFill(['google_subject_hash' => $this->identity()])->save();
        $flow = $this->start($portal);
        $user->forceFill($attributes)->save();
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect('/'.$portal.'/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull($user->refresh()->last_login_at);
    }

    public function test_link_cannot_be_completed_after_the_local_user_changes(): void
    {
        $user = $this->account();
        $other = User::factory()->create(['role' => 'client']);
        $this->actingAsInPortal($user, Portal::Client);
        $start = $this->post('/client/security/methods', ['operation' => 'link', 'password' => 'password'])->assertOk();
        $flow = $this->parameters($start->viewData('url'));
        $this->actingAs($other);
        $this->returnFromGoogle($flow)->assertRedirect('/client/security')->assertSessionHas('error');
        Http::assertNothingSent();
        $this->assertNull($user->refresh()->google_subject_hash);
        $this->assertNull($other->refresh()->google_subject_hash);
    }

    public function test_google_identity_linked_to_another_user_cannot_be_transferred(): void
    {
        $user = $this->account();
        $other = User::factory()->create(['role' => 'client']);
        $other->forceFill(['google_subject_hash' => $this->identity()])->save();
        $this->actingAsInPortal($user, Portal::Client);
        $start = $this->post('/client/security/methods', ['operation' => 'link', 'password' => 'password'])->assertOk();
        $flow = $this->parameters($start->viewData('url'));
        $this->provider($flow);
        $this->returnFromGoogle($flow)->assertRedirect('/client/security')->assertSessionHas('error');
        $this->assertNull($user->refresh()->google_subject_hash);
        $this->assertSame($this->identity(), $other->refresh()->google_subject_hash);
    }

    public function test_provider_error_is_redacted_and_existing_password_login_remains_available(): void
    {
        $user = $this->account();
        $flow = $this->start();
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'sensitive-marker'], 400)]);
        $this->returnFromGoogle($flow)->assertRedirect('/client/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertStringNotContainsString('sensitive-marker', serialize(session()->all()));
        $this->post('/client/login', ['email' => self::EMAIL, 'password' => 'password'])->assertRedirect('/client');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_privileged_user_needs_a_verified_method_before_linking_google(): void
    {
        $user = $this->account(User::ROLE_ADMIN);
        $this->actingAsInPortal($user, Portal::Admin);
        $this->get('/admin/security')->assertOk()->assertSee('Contact your workspace administrator')
            ->assertDontSee('name="operation"', false);
        $this->post('/admin/security/methods', ['operation' => 'link', 'password' => 'password'])
            ->assertSessionHasErrors('operation')->assertSessionMissing('google.pending');
        Http::assertNothingSent();
    }

    public function test_callback_is_bound_to_the_browser_and_cannot_be_used_after_disabling_google(): void
    {
        $first = $this->start();
        $second = $this->start();
        $original = session()->getId();
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
        $rejected = $this->returnFromGoogle($first);
        $this->assertTrue($rejected->status() === 419 || $rejected->isRedirect(route('portal.client.login')));
        $this->withCookie(config('session.cookie'), $original);
        config(['services.google.enabled' => false]);
        $this->returnFromGoogle($second)->assertSessionHas('error');
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public static function badClaims(): array
    {
        return [
            'issuer' => [['iss' => 'https://issuer.example.test']], 'audience' => [['aud' => 'wrong']],
            'authorized party' => [['azp' => 'wrong']], 'expiry' => [['exp' => time() - 10]],
            'nonce' => [['nonce' => 'unknown']], 'unverified email' => [['email_verified' => false]],
            'missing subject' => [['sub' => '']], 'signature' => [[], true],
        ];
    }

    #[DataProvider('badClaims')]
    public function test_invalid_tokens_are_rejected(array $claims, bool $wrongSignature = false): void
    {
        $user = $this->account();
        $user->forceFill(['google_subject_hash' => $this->identity()])->save();
        $flow = $this->start();
        $this->provider($flow, $claims, $wrongSignature);
        $this->returnFromGoogle($flow)->assertRedirect('/client/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull($user->refresh()->last_login_at);
    }
}
