<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SecurityMethod;
use App\Models\User;
use App\Services\MultiFactorSetupCodes;
use App\Services\PasskeyVerifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthAuditTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = '192.0.2.47';

    private const USER_AGENT = 'Authentication audit acceptance browser fixture';

    private const COOKIE = 'authentication-test-cookie-value';

    private const PASSWORD = 'An example password for audit acceptance';

    private const WRONG_PASSWORD = 'An incorrect password for audit acceptance';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withServerVariables(['REMOTE_ADDR' => self::SOURCE]);
        $this->withHeader('User-Agent', self::USER_AGENT);
        $this->withCredentials()->withCookie('audit-fixture', self::COOKIE);
    }

    public function test_sign_in_outcomes_and_completed_password_reset_are_recorded_without_secrets(): void
    {
        Notification::fake();
        $account = $this->account('client');
        $this->failSignIn($account->email);
        $this->post('/client/login', ['email' => $account->email, 'password' => self::PASSWORD])->assertRedirect('/client');
        $sessionId = session()->getId();
        $this->post('/client/logout')->assertRedirect('/client/login');
        $this->assertGuest();

        $token = Password::createToken($account);
        $replacement = 'A different password for audit acceptance';
        $this->post('/reset-password', [
            'email' => $account->email,
            'token' => $token,
            'password' => $replacement,
            'password_confirmation' => $replacement,
        ])->assertRedirect('/forgot-password')->assertSessionHas('success');

        $events = ['auth.failed', 'auth.login', 'auth.logout', 'auth.password_reset'];
        $logs = ActivityLog::query()->whereIn('event', $events)->orderBy('id')->get();
        $this->assertSame($events, $logs->pluck('event')->all());
        $this->assertSame([null, $account->getKey(), $account->getKey(), $account->getKey()], $logs->pluck('user_id')->all());
        foreach ($logs as $log) {
            $this->assertRedacted($log, [$account->email, $sessionId, $token, $replacement]);
        }
    }

    public function test_password_pair_restrictions_record_once_and_record_a_later_violation(): void
    {
        $this->freezeSecond();
        config(['auth_throttle.password_short_delay' => 1, 'auth_throttle.password_origin_limit' => 30]);
        $account = $this->account('client');

        foreach ([300, 600] as $seconds) {
            $alreadyRecorded = $this->restrictions()->count();
            for ($attempt = 0; $attempt < 5; $attempt++) {
                if ($attempt >= 3) {
                    $this->travel(1)->seconds();
                }
                if ($attempt === 4) {
                    $this->assertCount($alreadyRecorded, $this->restrictions());
                }
                $this->failSignIn($account->email);
            }

            foreach ([1, 2, 3] as $retry) {
                $this->postJson('/client/login', ['email' => $account->email, 'password' => self::PASSWORD])
                    ->assertStatus(429)->assertHeader('Retry-After', (string) $seconds)->assertDontSee($account->email);
            }

            $logs = $this->restrictions();
            $this->assertCount($alreadyRecorded + 1, $logs);
            $this->assertRestriction($logs->last(), 'password_account_origin', $seconds, 'client', [$account->email]);
            $this->travel($seconds)->seconds();
        }
        $this->assertGuest();
    }

    #[DataProvider('passwordRestrictionScopes')]
    public function test_other_password_restrictions_emit_one_redacted_event(string $scope, bool $distributed, int $seconds): void
    {
        $this->freezeSecond();
        config(['auth_throttle.password_origin_limit' => 10, 'auth_throttle.password_account_limit' => 10]);
        $account = $this->account('client');

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $distributed ? "198.51.100.{$attempt}" : self::SOURCE]);
            $this->failSignIn($distributed ? $account->email : "other-{$attempt}@example.test");
        }

        $this->withServerVariables(['REMOTE_ADDR' => $distributed ? '198.51.100.11' : self::SOURCE]);
        foreach ([1, 2, 3] as $retry) {
            $this->postJson('/client/login', ['email' => $account->email, 'password' => self::PASSWORD])
                ->assertStatus(429)->assertHeader('Retry-After', (string) $seconds)->assertDontSee($account->email);
        }
        $this->assertCount(1, $logs = $this->restrictions());
        $this->assertRestriction($logs->first(), $scope, $seconds, 'client', [$account->email, '198.51.100.10', '198.51.100.11']);
    }

    public static function passwordRestrictionScopes(): array
    {
        return [
            'unfamiliar sources' => ['password_unfamiliar_origin', true, 300],
            'one busy source' => ['password_origin', false, 60],
        ];
    }

    public function test_recovery_quota_denials_keep_the_neutral_response_and_deduplicate_events(): void
    {
        Queue::fake();
        $start = $this->freezeSecond();
        config([
            'auth_throttle.recovery_account_limit' => 3,
            'auth_throttle.recovery_source_limit' => 10,
            'auth_throttle.recovery_spacing' => 60,
        ]);
        $account = $this->account('client');
        foreach ([0, 60, 120] as $offset) {
            $this->travelTo($start->copy()->addSeconds($offset));
            $this->post('/forgot-password', ['email' => $account->email])->assertRedirect('/forgot-password');
        }
        $neutralMessage = session('success');
        $this->assertNotEmpty($neutralMessage);
        $this->assertCount(0, $this->restrictions());
        foreach ([1, 2, 3] as $retry) {
            $this->post('/forgot-password', ['email' => $account->email])
                ->assertRedirect('/forgot-password')->assertSessionHas('success', $neutralMessage);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.48']);
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post('/forgot-password', ['email' => "unknown-{$attempt}@example.test"])
                ->assertRedirect('/forgot-password')->assertSessionHas('success', $neutralMessage);
        }
        $missing = 'not-an-account@example.test';
        foreach ([1, 2, 3] as $retry) {
            $this->post('/forgot-password', ['email' => $missing])
                ->assertRedirect('/forgot-password')->assertSessionHas('success', $neutralMessage);
        }

        $this->assertCount(2, $logs = $this->restrictions());
        $this->assertRestriction($logs[0], 'password_recovery_account', 780, secrets: [$account->email]);
        $this->assertRestriction($logs[1], 'password_recovery_origin', 3600, secrets: [$missing, '192.0.2.48']);
    }

    public function test_mfa_setup_limit_audits_the_invalidated_challenge_once_without_recording_codes(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect(route('mfa.show'));
        $code = app(MultiFactorSetupCodes::class)->issueOperatorCode($admin);
        $wrong = $code === '47963825' ? '84719256' : '47963825';

        for ($attempt = 1; $attempt <= 7; $attempt++) {
            if ($attempt === 5) {
                $this->assertCount(0, $this->restrictions());
            }
            $this->postJson(route('mfa.setup.verify'), ['setup_code' => $wrong])
                ->assertUnprocessable()->assertJsonValidationErrors('setup_code');
        }

        $this->assertCount(1, $logs = $this->restrictions());
        $this->assertSame($admin->getKey(), $logs->first()->user_id);
        $this->assertRestriction($logs->first(), 'mfa_setup', 0, 'admin', [$admin->email, $code, $wrong]);
        $this->assertGuest();
    }

    public function test_verified_passkey_enrollment_and_recovery_are_audited_without_credentials(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $method = new SecurityMethod(['user_id' => $admin->id, 'credential_id' => 'audit-passkey-id', 'public_key' => 'audit-public-key']);
        // The production verifier is tested separately. This fixture drives the audited HTTP transitions.
        $verifier = Mockery::mock(PasskeyVerifier::class);
        $verifier->shouldReceive('registrationOptions')->once()->andReturn('{"challenge":"audit-registration-options"}');
        $verifier->shouldReceive('register')->once()->andReturnUsing(function () use ($method): SecurityMethod {
            $method->forceFill(['credential_record' => ['fixture' => 'audit-credential-record']])->save();

            return $method;
        });
        $verifier->shouldReceive('assertionOptions')->once()->andReturn('{"challenge":"audit-assertion-options"}');
        $verifier->shouldReceive('verify')->once()->andReturnUsing(function () use ($method): SecurityMethod {
            $method->forceFill(['verified_at' => now()])->save();

            return $method;
        });
        $this->app->instance(PasskeyVerifier::class, $verifier);

        $credentials = ['email' => $admin->email, 'password' => self::PASSWORD];
        $this->post('/admin/login', $credentials)->assertRedirect(route('mfa.show'));
        $setupCode = app(MultiFactorSetupCodes::class)->issueOperatorCode($admin);
        $this->post(route('mfa.setup.verify'), ['setup_code' => $setupCode])->assertRedirect(route('mfa.show'));
        $this->postJson(route('mfa.passkey.registration'))->assertOk();
        $this->postJson(route('mfa.passkey.register'), ['credential' => '{"fixture":"audit-registration-credential"}'])->assertOk();
        $this->postJson(route('mfa.passkey.assertion'))->assertOk();
        $proof = $this->postJson(route('mfa.passkey.verify'), ['credential' => '{"fixture":"audit-assertion-credential"}'])->assertOk();
        $recoveryCode = $proof->json('recovery_codes.0');
        $this->assertNotEmpty($recoveryCode);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->post('/admin/login', $credentials)->assertRedirect(route('mfa.show'));
        $invalidRecovery = 'rejected-recovery-audit-fixture';
        $this->postJson(route('mfa.recovery'), ['recovery_code' => $invalidRecovery])
            ->assertUnprocessable()->assertJsonValidationErrors('recovery_code');
        $failure = ActivityLog::query()->where('event', 'auth.failed')->sole();
        $this->assertSame($admin->getKey(), $failure->user_id);
        $this->assertSame(['portal' => 'admin', 'stage' => 'mfa'], $failure->properties);
        $this->assertRedacted($failure, [$invalidRecovery, $recoveryCode]);
        $this->post(route('mfa.recovery'), ['recovery_code' => $recoveryCode])->assertRedirect('/admin/dashboard');

        $events = ['auth.mfa.enrolled', 'auth.mfa.recovered'];
        $logs = ActivityLog::query()->whereIn('event', $events)->orderBy('id')->get();
        $this->assertSame($events, $logs->pluck('event')->all());
        $this->assertSame([$admin->getKey(), $admin->getKey()], $logs->pluck('user_id')->all());
        $this->assertSame($method->getKey(), $logs->first()->properties['method_id']);
        foreach ($logs as $log) {
            $this->assertRedacted($log, [
                $admin->email, $setupCode, $recoveryCode, 'audit-passkey-id', 'audit-public-key',
                'audit-registration-options', 'audit-assertion-options', 'audit-registration-credential', 'audit-assertion-credential',
            ]);
        }
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'password' => self::PASSWORD]);
    }

    private function failSignIn(string $email): void
    {
        $this->post('/client/login', ['email' => $email, 'password' => self::WRONG_PASSWORD])
            ->assertRedirect('/client/login')->assertSessionHasErrors('email');
    }

    private function restrictions(): Collection
    {
        return ActivityLog::query()->where('event', 'auth.restricted')->orderBy('id')->get();
    }

    private function assertRestriction(ActivityLog $log, string $scope, int $seconds, ?string $portal = null, array $secrets = []): void
    {
        $this->assertSame($scope, $log->properties['scope']);
        $this->assertSame($seconds, $log->properties['duration_seconds']);
        if ($portal !== null) {
            $this->assertSame($portal, $log->properties['portal']);
        }
        $this->assertRedacted($log, $secrets);
    }

    private function assertRedacted(ActivityLog $log, array $secrets): void
    {
        $this->assertNull($log->ip_address);
        $this->assertNull($log->user_agent);
        $stored = json_encode($log->getAttributes(), JSON_THROW_ON_ERROR);
        foreach ([self::SOURCE, self::USER_AGENT, self::COOKIE, self::PASSWORD, self::WRONG_PASSWORD, ...$secrets] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }
}
