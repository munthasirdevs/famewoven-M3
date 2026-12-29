<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Notifications\OnboardingLink;
use App\Support\AnalyticsConsent;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RequestForgeryTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://workspace.example.test';

    private const EXTRA_ORIGIN = 'https://staff.example.test:9443';

    private const OTHER_ORIGIN = 'https://other.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => self::ORIGIN, 'app.trusted_origins' => [self::EXTRA_ORIGIN]]);
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    #[DataProvider('approvedHeaders')]
    public function test_valid_session_token_allows_sign_in_with_approved_origin_or_headerless_fallback(array $headers): void
    {
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $token = $this->openForm('/client/login');

        $this->post(self::ORIGIN.'/client/login', [
            'email' => $client->email, 'password' => 'password', '_token' => $token,
        ], $headers)->assertRedirect(self::ORIGIN.'/client');
        $this->assertAuthenticatedAs($client);
    }

    public static function approvedHeaders(): array
    {
        return [
            'effective default HTTPS port' => [[
                'Origin' => self::ORIGIN.':443',
                'Referer' => self::ORIGIN.'/client/login?source=test',
            ]],
            'configured extra origin and port' => [[
                'Origin' => self::EXTRA_ORIGIN,
                'Referer' => self::EXTRA_ORIGIN.'/workspace',
            ]],
            'approved referer only' => [['Referer' => self::ORIGIN.':443/client/login']],
            'session token without origin metadata' => [[]],
        ];
    }

    public function test_login_rejects_wrong_or_missing_token_despite_approved_origin_and_same_origin_fetch_metadata(): void
    {
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $token = $this->openForm('/client/login');
        $credentials = ['email' => $client->email, 'password' => 'password'];
        $headers = ['Origin' => self::ORIGIN, 'Sec-Fetch-Site' => 'same-origin'];

        $this->post(self::ORIGIN.'/client/login', $credentials, $headers)->assertStatus(419);
        $this->post(self::ORIGIN.'/client/login', $credentials, [...$headers, 'X-CSRF-TOKEN' => 'incorrect-token'])->assertStatus(419);
        $this->assertGuest();
        $this->assertNull($client->refresh()->last_login_at);

        $this->post(self::ORIGIN.'/client/login', $credentials, [...$headers, 'X-CSRF-TOKEN' => $token])
            ->assertRedirect(self::ORIGIN.'/client');
        $this->assertAuthenticatedAs($client);
    }

    #[DataProvider('unapprovedHeaders')]
    public function test_protected_profile_write_rejects_unapproved_request_metadata_even_with_the_token(array $headers): void
    {
        $staff = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $this->signInStaff($staff);

        $this->patch(self::ORIGIN.'/admin/profile', [
            'name' => 'Unapproved change', 'email' => $staff->email, '_token' => session()->token(),
        ], $headers)->assertStatus(419);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'name' => $staff->name]);
        $this->assertAuthenticatedAs($staff);
    }

    public static function unapprovedHeaders(): array
    {
        return [
            'foreign origin' => [['Origin' => self::OTHER_ORIGIN, 'Sec-Fetch-Site' => 'cross-site']],
            'opaque origin' => [['Origin' => 'null']],
            'foreign referer' => [['Referer' => self::OTHER_ORIGIN.'/profile']],
            'opaque referer' => [['Referer' => 'null']],
            'mismatched effective port' => [['Origin' => self::ORIGIN.':444']],
            'unapproved alternate-origin port' => [['Origin' => 'https://staff.example.test:9444']],
            'cross-site fetch without origin or referer' => [['Sec-Fetch-Site' => 'cross-site']],
            'approved origin and foreign referer' => [['Origin' => self::ORIGIN, 'Referer' => self::OTHER_ORIGIN.'/profile']],
            'foreign origin and approved referer' => [['Origin' => self::OTHER_ORIGIN, 'Referer' => self::ORIGIN.'/admin/profile']],
        ];
    }

    public function test_host_header_does_not_add_a_new_approved_origin(): void
    {
        $staff = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $this->signInStaff($staff);

        $this->patch(self::OTHER_ORIGIN.'/admin/profile', [
            'name' => 'Unapproved host change', 'email' => $staff->email, '_token' => session()->token(),
        ], ['Origin' => self::OTHER_ORIGIN, 'Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'name' => $staff->name]);
    }

    public function test_protected_profile_write_requires_the_token_and_accepts_an_approved_request(): void
    {
        $staff = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $this->signInStaff($staff);
        $data = ['name' => 'Approved change', 'email' => $staff->email];
        $headers = ['Origin' => self::ORIGIN, 'Referer' => self::ORIGIN.'/admin/profile', 'Sec-Fetch-Site' => 'same-origin'];

        $this->patch(self::ORIGIN.'/admin/profile', $data, $headers)->assertStatus(419);
        $this->patch(self::ORIGIN.'/admin/profile', [...$data, '_token' => 'incorrect-token'], $headers)->assertStatus(419);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'name' => $staff->name]);

        $this->patch(self::ORIGIN.'/admin/profile', [...$data, '_token' => session()->token()], $headers)
            ->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'name' => $data['name']]);
    }

    public function test_opening_lifecycle_links_from_email_leaves_tokens_and_business_state_untouched(): void
    {
        Notification::fake();
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $resetToken = Password::createToken($client);
        $password = $client->getAuthPassword();
        $emailHeaders = ['Referer' => self::OTHER_ORIGIN.'/message', 'Sec-Fetch-Site' => 'cross-site'];

        $this->get(self::ORIGIN.'/reset-password/'.$resetToken.'?'.http_build_query(['email' => $client->email]), $emailHeaders)
            ->assertOk()->assertSee('Set a new password');
        $this->assertTrue(Password::tokenExists($client, $resetToken));
        $this->assertSame($password, $client->refresh()->getAuthPassword());
        $this->assertDatabaseMissing('activity_logs', ['event' => 'auth.password_reset', 'user_id' => $client->id]);

        $email = 'onboarding-link-fixture@example.test';
        $token = $this->openForm('/client/signup');
        $this->post(self::ORIGIN.'/client/signup', ['name' => 'Invite fixture', 'email' => $email, '_token' => $token], ['Origin' => self::ORIGIN])
            ->assertRedirect()->assertSessionDoesntHaveErrors();
        $link = null;
        Notification::assertSentOnDemand(OnboardingLink::class, function (OnboardingLink $notice) use (&$link): bool {
            $link = $notice->url;

            return true;
        });
        $this->assertIsString($link);
        $registration = OnboardingRequest::query()->where('email', $email)->sole();
        $before = $registration->getAttributes();

        $this->get($link, $emailHeaders)->assertOk()->assertSee('Verify your email');
        $this->assertSame($before, $registration->refresh()->getAttributes());
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertGuest();
    }

    public function test_analytics_preference_requires_the_current_session_token_and_approved_origin(): void
    {
        $token = $this->openForm('/');
        $this->withCredentials();
        $endpoint = self::ORIGIN.route('privacy.analytics-preference', absolute: false);
        $choice = ['choice' => 'analytics'];

        $this->postJson($endpoint, $choice, ['Origin' => self::ORIGIN])
            ->assertStatus(419)->assertCookieMissing(AnalyticsConsent::COOKIE_NAME);
        $this->postJson($endpoint, $choice, ['Origin' => self::OTHER_ORIGIN, 'X-CSRF-TOKEN' => $token])
            ->assertStatus(419)->assertCookieMissing(AnalyticsConsent::COOKIE_NAME);
        $this->postJson($endpoint, $choice, ['Origin' => self::ORIGIN, 'X-CSRF-TOKEN' => $token])
            ->assertOk()->assertCookie(AnalyticsConsent::COOKIE_NAME);
    }

    public function test_local_environment_accepts_loopback_origin_aliases_while_rejecting_foreign_origins(): void
    {
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $previousEnv = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            config(['app.url' => 'http://localhost:8000', 'app.trusted_origins' => []]);
            $this->get('http://127.0.0.1:8000/client/login')->assertOk();
            $this->withCookie(config('session.cookie'), session()->getId());
            $token = session()->token();

            $this->post('http://127.0.0.1:8000/client/login', [
                'email' => $client->email,
                'password' => 'password',
                '_token' => $token,
            ], [
                'Origin' => 'http://127.0.0.1:8000',
                'Referer' => 'http://127.0.0.1:8000/client/login',
                'Sec-Fetch-Site' => 'same-origin',
            ])->assertRedirect('http://127.0.0.1:8000/client');

            $this->post('http://127.0.0.1:8000/client/logout', ['_token' => session()->token()], [
                'Origin' => self::OTHER_ORIGIN,
            ])->assertStatus(419);
        } finally {
            $this->app['env'] = $previousEnv;
        }
    }

    public function test_local_cookie_routes_follow_the_actual_loopback_port_and_still_require_a_session(): void
    {
        $original = $this->app['env'];
        $this->app['env'] = 'local';
        try {
            config(['app.url' => 'http://localhost:8000', 'app.trusted_origins' => []]);
            $origin = 'http://127.0.0.1:8127';
            $url = $origin.'/privacy/analytics-preference';
            $this->get($origin.'/cookie-preferences')->assertOk();
            $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
            $headers = ['Origin' => $origin, 'Referer' => $origin.'/cookie-preferences', 'Sec-Fetch-Site' => 'same-origin'];
            $body = ['choice' => 'analytics'];
            $this->postJson($url, $body, $headers)->assertStatus(419);
            $headers['X-CSRF-TOKEN'] = session()->token();
            $this->postJson($url, $body, [...$headers, 'Origin' => 'http://127.0.0.1:8128'])->assertStatus(419);
            $this->postJson($url, $body, [...$headers, 'Sec-Fetch-Site' => 'cross-site'])->assertStatus(419);
            $this->postJson($url, $body, $headers)->assertOk()->assertCookie(AnalyticsConsent::COOKIE_NAME);
            $this->postJson($origin.'/privacy/analytics-delete', [], $headers)->assertOk()->assertJsonPath('status', 'fulfilled');
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_cookie_status_refreshes_the_form_token_after_session_loss(): void
    {
        $old = $this->openForm('/cookie-preferences');
        session()->regenerateToken();
        session()->save();
        $url = self::ORIGIN.'/privacy/analytics-preference';
        $this->withCredentials();
        $headers = ['Origin' => self::ORIGIN, 'X-CSRF-TOKEN' => $old];
        $this->postJson($url, ['choice' => 'essential'], $headers)->assertStatus(419);
        $result = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(session()->token(), $result->json('csrf_token'));
        $this->assertNotSame($old, $result->json('csrf_token'));
        $this->postJson($url, ['choice' => 'essential'], [...$headers, 'X-CSRF-TOKEN' => $result->json('csrf_token')])
            ->assertOk()->assertCookie(AnalyticsConsent::COOKIE_NAME);
    }

    private function openForm(string $path): string
    {
        $this->get(self::ORIGIN.$path)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());

        return session()->token();
    }

    private function signInStaff(User $staff): void
    {
        $token = $this->openForm('/admin/login');
        $this->post(self::ORIGIN.'/admin/login', [
            'email' => $staff->email, 'password' => 'password', '_token' => $token,
        ], ['Origin' => self::ORIGIN])->assertRedirect(self::ORIGIN.'/admin/dashboard');
        $this->assertAuthenticatedAs($staff);
        $this->withCookie(config('session.cookie'), session()->getId());
    }
}
