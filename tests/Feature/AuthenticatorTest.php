<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Services\Authenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\TestCase;

class AuthenticatorTest extends TestCase
{
    use RefreshDatabase;

    private User $account;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['security.authenticator_enrollment' => true, 'security.passkey_enrollment' => true]);
        $this->freezeSecond();
        $this->account = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $this->actingAsInPortal($this->account, Portal::Client);
    }

    private function setupApp(): TOTP
    {
        $this->get('/client/security')->assertOk()->assertSee('Set up authenticator app')->assertSee('Add a passkey');
        $response = $this->post('/client/security/methods', ['operation' => 'authenticator', 'password' => 'password'])
            ->assertOk()->assertSee('data:image/svg+xml;base64,', false)->assertSee('setup_code')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Cache-Control', 'no-store, private');
        $secret = $response->viewData('secret');
        $this->assertStringNotContainsString($secret, serialize(session()->all()));
        $this->assertNull($this->account->refresh()->authenticator_secret);
        $this->withCookie(config('session.cookie'), session()->getId());

        return TOTP::createFromSecret($secret, new NativeClock);
    }

    private function enroll(): array
    {
        $otp = $this->setupApp();
        $result = $this->post('/client/security/methods/authenticator', ['setup_code' => $otp->at(now()->timestamp)])
            ->assertOk()->assertSee('Save your recovery codes')->assertSessionMissing('security_change');
        $codes = $result->viewData('codes');
        $this->assertCount(10, $codes);
        $this->assertNotSame($otp->getSecret(), DB::table('users')->value('authenticator_secret'));
        $this->assertArrayNotHasKey('authenticator_secret', $this->account->refresh()->toArray());
        $this->assertStringNotContainsString($codes[0], serialize(session()->all()));
        $this->withCookie(config('session.cookie'), session()->getId());

        return [$otp, $codes];
    }

    private function passwordLogin(): void
    {
        $this->post('/client/logout')->assertRedirect();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/client/login', ['email' => $this->account->email, 'password' => 'password'])
            ->assertRedirect('/auth/mfa');
        $this->assertGuest();
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    public function test_enrollment_requires_fresh_codes_and_an_enrolled_user_keeps_mfa_when_setup_is_disabled(): void
    {
        [$otp] = $this->enroll();
        config(['security.authenticator_enrollment' => false]);
        $this->passwordLogin();
        $this->get('/auth/mfa')->assertOk()->assertSee('Authenticator code')->assertDontSee('Use my passkey');
        $this->post('/auth/mfa/authenticator', ['otp' => $otp->at(now()->timestamp)])->assertSessionHasErrors('otp');
        $this->assertGuest();
        $this->travel(30)->seconds();
        $code = $otp->at(now()->timestamp);
        $this->post('/auth/mfa/authenticator', ['otp' => $code])->assertRedirect('/client');
        $this->assertAuthenticatedAs($this->account);
        $this->assertFalse(app(Authenticator::class)->consume($this->account, $code));
    }

    public function test_authenticator_only_recovery_code_can_be_used_once(): void
    {
        [, $codes] = $this->enroll();
        $this->passwordLogin();
        $this->post('/auth/mfa/recovery', ['recovery_code' => $codes[0]])->assertRedirect('/client');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->passwordLogin();
        $this->post('/auth/mfa/recovery', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_setup_expires_and_does_not_enable_mfa(): void
    {
        $otp = $this->setupApp();
        $this->travel(6)->minutes();
        $this->post('/client/security/methods/authenticator', ['setup_code' => $otp->at(now()->timestamp)])->assertStatus(419);
        $this->assertNull($this->account->refresh()->authenticator_secret);
    }

    public function test_fresh_proof_is_required_to_replace_codes_or_remove_a_method(): void
    {
        [$otp, $codes] = $this->enroll();
        $change = ['operation' => 'codes', 'password' => 'password'];
        $this->post('/client/security/methods', $change)->assertSessionHasErrors('otp');
        $this->travel(30)->seconds();
        $newCodes = $this->post('/client/security/methods', $change + ['otp' => $otp->at(now()->timestamp)])
            ->assertOk()->viewData('codes');
        $this->assertNotSame($codes, $newCodes);
        $this->assertDatabaseCount('multi_factor_recovery_codes', 10);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->travel(30)->seconds();
        $this->post('/client/security/methods', [
            'operation' => 'remove-app', 'password' => 'password', 'otp' => $otp->at(now()->timestamp),
        ])->assertStatus(409);
        $this->assertNotNull($this->account->refresh()->authenticator_secret);
    }
}
