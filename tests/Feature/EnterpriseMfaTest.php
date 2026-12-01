<?php

namespace Tests\Feature;

use App\Enums\OnboardingStatus;
use App\Models\OnboardingRequest;
use App\Models\SecurityMethod;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\MultiFactorSetupCode;
use App\Services\MultiFactorRecoveryCodes;
use App\Services\MultiFactorSetupCodes;
use App\Services\PasskeyVerifier;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnterpriseMfaTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Example account password for MFA tests';

    public static function privilegedRoles(): array
    {
        return [[User::ROLE_ADMIN], [User::ROLE_SUPER_ADMIN]];
    }

    #[DataProvider('privilegedRoles')]
    public function test_privileged_password_login_starts_an_account_bound_challenge_without_authenticating(string $role): void
    {
        $account = $this->account($role);

        $this->submitPassword($account)->assertRedirect(route('mfa.show'))
            ->assertSessionHas('mfa.pending.user_id', $account->id)
            ->assertSessionHas('mfa.pending.portal', 'admin')
            ->assertSessionHas('mfa.pending.expires_at')
            ->assertSessionHas('mfa.pending.password_fingerprint', fn ($fingerprint) => is_string($fingerprint) && $fingerprint !== '' && $fingerprint !== self::PASSWORD
            );

        $this->assertGuest();
        $this->assertNull($account->refresh()->last_login_at);
        $this->get(route('mfa.show'))->assertOk();
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
    }

    public static function unprivilegedStaffRoles(): array
    {
        return [[User::ROLE_EDITOR], [User::ROLE_VIEWER]];
    }

    #[DataProvider('unprivilegedStaffRoles')]
    public function test_editor_and_viewer_can_sign_in_directly(string $role): void
    {
        $account = $this->account($role);

        $this->submitPassword($account)->assertRedirect('/admin/dashboard')->assertSessionMissing('mfa.pending');
        $this->assertAuthenticatedAs($account);
        $this->assertPermittedDashboard($role);
    }

    public function test_legacy_privileged_session_without_mfa_is_denied_by_both_portals(): void
    {
        $account = $this->account(User::ROLE_ADMIN);
        $account->memberships()->create(['workspace_id' => Workspace::defaultId(), 'role' => 'client']);

        $this->actingAs($account)->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $this->actingAs($account)->get('/client')->assertRedirect(route('portal.client.login'));
        $this->assertGuest();
    }

    public function test_sensitive_module_grants_require_mfa_for_staff_without_an_admin_role(): void
    {
        foreach (['access-finance', 'access-god-settings'] as $ability) {
            $account = $this->account(User::ROLE_EDITOR);
            Gate::define($ability, fn (User $user): bool => $user->is($account));

            $this->submitPassword($account)->assertRedirect(route('mfa.show'));
            $this->assertGuest();
        }
    }

    public function test_operator_setup_code_is_consumed_without_granting_an_authenticated_session(): void
    {
        $account = $this->account(User::ROLE_ADMIN);
        $code = app(MultiFactorSetupCodes::class)->issueOperatorCode($account);

        $this->submitPassword($account)->assertRedirect(route('mfa.show'));
        $this->post(route('mfa.setup.verify'), ['setup_code' => $code])
            ->assertRedirect(route('mfa.show'))->assertSessionHas('mfa.pending.setup_verified', true);
        $this->assertGuest();

        $this->submitPassword($account)->assertRedirect(route('mfa.show'));
        $this->from(route('mfa.show'))->post(route('mfa.setup.verify'), ['setup_code' => $code])
            ->assertRedirect(route('mfa.show'))->assertSessionHasErrors('setup_code');
    }

    public function test_passkey_enrollment_requires_mailbox_proof_and_a_fresh_assertion_to_sign_in(): void
    {
        Notification::fake();
        $account = $this->account(User::ROLE_SUPER_ADMIN);
        $registrationOptions = '{"challenge":"registration-fixture"}';
        $assertionOptions = '{"challenge":"assertion-fixture"}';
        $registrationCredential = '{"fixture":"registration"}';
        $assertionCredential = '{"fixture":"assertion"}';
        $method = new SecurityMethod([
            'user_id' => $account->id,
            'credential_id' => 'fixture-credential-id',
            'public_key' => 'opaque-test-value',
        ]);

        // The verifier owns WebAuthn validation. This double only drives the HTTP flow.
        $verifier = Mockery::mock(PasskeyVerifier::class);
        $sameAccount = Mockery::on(fn ($user) => $user instanceof User && $user->is($account));
        $verifier->shouldReceive('registrationOptions')->once()->with($sameAccount)
            ->andReturn($registrationOptions);
        $verifier->shouldReceive('register')->once()->with($sameAccount, $registrationCredential, $registrationOptions)
            ->andReturnUsing(function () use ($method): SecurityMethod {
                $method->forceFill(['credential_record' => ['fixture' => 'registered credential metadata']])->save();

                return $method;
            });
        $sameEnrollment = Mockery::on(fn ($enrollment) => $enrollment instanceof SecurityMethod && $enrollment->is($method));
        $verifier->shouldReceive('assertionOptions')->once()->with($sameAccount, $sameEnrollment)
            ->andReturn($assertionOptions);
        $verifier->shouldReceive('verify')->once()->with($sameAccount, $assertionCredential, $assertionOptions)
            ->andReturnUsing(function () use ($method): SecurityMethod {
                $method->forceFill(['verified_at' => now()])->save();

                return $method;
            });
        $this->app->instance(PasskeyVerifier::class, $verifier);

        $this->submitPassword($account)->assertRedirect(route('mfa.show'));
        $this->postJson(route('mfa.passkey.registration'))->assertClientError();
        $this->assertGuest();

        $this->post(route('mfa.email'))->assertRedirect(route('mfa.show'));
        $this->post(route('mfa.setup.verify'), ['setup_code' => $this->setupCode($account)])
            ->assertRedirect(route('mfa.show'))->assertSessionDoesntHaveErrors();
        $this->assertGuest();

        $this->postJson(route('mfa.passkey.registration'))->assertOk()
            ->assertJsonPath('options.challenge', 'registration-fixture');
        $this->postJson(route('mfa.passkey.register'), ['credential' => $registrationCredential])->assertOk()
            ->assertJsonPath('redirect', route('mfa.show'));
        $this->assertGuest();
        $this->assertNull($method->refresh()->verified_at);

        $this->postJson(route('mfa.passkey.assertion'))->assertOk()
            ->assertJsonPath('options.challenge', 'assertion-fixture');
        $this->postJson(route('mfa.passkey.verify'), ['credential' => $assertionCredential])->assertOk()
            ->assertJsonPath('redirect', route('admin.dashboard'))
            ->assertJsonStructure(['recovery_codes']);

        $this->assertAuthenticatedAs($account);
        $this->assertNotNull($method->refresh()->verified_at);
        $this->assertPermittedDashboard('administrator');
    }

    public function test_a_recovery_code_completes_one_sign_in_and_cannot_be_reused(): void
    {
        $account = $this->account(User::ROLE_ADMIN);
        $method = $account->securityMethods()->create([
            'credential_id' => 'verified-credential-fixture',
            'public_key' => 'opaque-test-value',
        ]);
        $method->forceFill([
            'verified_at' => now(),
            'credential_record' => ['fixture' => 'verified credential metadata'],
        ])->save();
        $codes = app(MultiFactorRecoveryCodes::class)->issue($account);
        $recoveryCode = $codes[0];

        $this->submitPassword($account)->assertRedirect(route('mfa.show'));
        $this->post(route('mfa.recovery'), ['recovery_code' => $recoveryCode])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($account);
        $this->assertPermittedDashboard('administrator');

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->submitPassword($account)->assertRedirect(route('mfa.show'));
        $this->from(route('mfa.show'))->post(route('mfa.recovery'), ['recovery_code' => $recoveryCode])
            ->assertRedirect(route('mfa.show'))->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    private function assertPermittedDashboard(string $mode): void
    {
        OnboardingRequest::query()->create([
            'workspace_id' => Workspace::defaultId(),
            'name' => 'Private dashboard access request fixture',
            'email' => 'private-dashboard-request@example.test',
            'purpose' => 'client',
            'role' => 'client',
            'status' => OnboardingStatus::PendingApproval,
            'verified_at' => now()->subHour(),
            'expires_at' => now()->addHour(),
        ]);
        $expectedCards = match ($mode) {
            'administrator' => ['access-requests', 'strategy-review', 'creator-review', 'active-staff', 'traffic-today'],
            'editor' => ['strategy-review', 'creator-review'],
            'viewer' => ['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'],
        };

        DB::enableQueryLog();
        try {
            $response = $this->get(route('admin.dashboard'));
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $response->assertOk()->assertViewHas('dashboardMode', $mode)
            ->assertViewMissing('systemInfo')->assertViewMissing('recentActivities')
            ->assertDontSee('Private dashboard access request fixture')
            ->assertDontSee('private-dashboard-request@example.test');
        $cards = $response->viewData('cards');
        $this->assertEqualsCanonicalizing($expectedCards, array_column($cards, 'key'));
        $governance = array_column($cards, 'value', 'key')['access-requests'] ?? null;
        $this->assertSame($mode === 'administrator' ? 1 : null, $governance);

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertCount(1, $xpath->query('//*[@data-dashboard-mode="'.$mode.'"]'));
        $renderedCards = $xpath->query('//*[@data-dashboard-card]/@data-dashboard-card');
        $this->assertEqualsCanonicalizing($expectedCards, array_map(fn ($card) => $card->nodeValue, iterator_to_array($renderedCards)));

        $readsAccessRequests = collect($queries)->contains(fn (string $query) => str_contains($query, 'onboarding_requests'));
        $this->assertSame($mode === 'administrator', $readsAccessRequests);
        $deniedQueries = array_filter($queries, fn (string $query) => preg_match('/\b(?:activity_logs|invoices|invoice_items|invoice_payments)\b/i', $query));
        $this->assertSame([], $deniedQueries);
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'password' => self::PASSWORD]);
    }

    private function submitPassword(User $account): TestResponse
    {
        return $this->post('/admin/login', ['email' => $account->email, 'password' => self::PASSWORD]);
    }

    private function setupCode(User $account): string
    {
        $notification = Notification::sent($account, MultiFactorSetupCode::class)->last()
            ?? Notification::sent(
                new AnonymousNotifiable,
                MultiFactorSetupCode::class,
                fn (MultiFactorSetupCode $code, array $channels, AnonymousNotifiable $recipient) => in_array('mail', $channels, true) && $recipient->routeNotificationFor('mail') === $account->email
            )->last();

        $this->assertInstanceOf(MultiFactorSetupCode::class, $notification);

        return (string) $notification->code;
    }
}
