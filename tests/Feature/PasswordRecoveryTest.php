<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordRecoveryLink;
use App\Models\User;
use App\Notifications\PasswordChangedNotice;
use App\Notifications\PortalPasswordReset;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const REPLACEMENT_PASSWORD = 'Correct orange paper lantern';

    public function test_only_verified_active_accounts_receive_a_link_with_the_same_public_response(): void
    {
        Queue::fake();
        Notification::fake();
        config(['app.url' => 'https://workspace.example.test']);
        $verified = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $unverified = User::factory()->unverified()->create(['status' => 'active']);
        $suspended = User::factory()->create(['status' => 'suspended']);
        $endpoint = 'https://untrusted.example.test/forgot-password';

        $verifiedResult = $this->post($endpoint, ['email' => $verified->email, 'portal' => 'client'])->assertRedirect();
        $redirect = $verifiedResult->headers->get('Location');
        $this->assertSame('/forgot-password', parse_url($redirect, PHP_URL_PATH));
        $message = session('success');
        $this->assertNotEmpty($message);

        foreach ([$unverified->email, $suspended->email, 'unknown@example.test'] as $email) {
            $this->post($endpoint, ['email' => $email, 'portal' => 'client'])
                ->assertRedirect($redirect)
                ->assertSessionHas('success', $message);
        }

        Notification::assertNothingSent();
        Queue::assertPushed(SendPasswordRecoveryLink::class, 4);
        foreach (Queue::pushed(SendPasswordRecoveryLink::class) as $job) {
            $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
            app()->call([$job, 'handle']);
        }

        Notification::assertCount(1);
        $notice = Notification::sent($verified, PortalPasswordReset::class)->sole();
        $url = $notice->toMail($verified)->actionUrl;
        $this->assertStringStartsWith('https://workspace.example.test/reset-password/', $url);
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $parameters);
        $this->assertSame($verified->email, $parameters['email'] ?? null);
        $this->assertSame('client', $parameters['portal'] ?? null);
    }

    public function test_password_reset_link_can_only_change_the_password_once(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $method = $user->securityMethods()->create([
            'credential_id' => 'installed-passkey-fixture',
            'public_key' => 'opaque-test-value',
        ]);
        $method->forceFill([
            'verified_at' => now(),
            'credential_record' => ['fixture' => 'verified credential metadata'],
        ])->save();
        $securityMethod = $method->refresh()->getAttributes();
        $token = Password::createToken($user);

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'strict-origin')
            ->assertSee('Set a new password');

        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => self::REPLACEMENT_PASSWORD,
            'password_confirmation' => self::REPLACEMENT_PASSWORD,
        ];
        $this->post('/reset-password', $payload)->assertSessionHas('success')->assertDontSee(self::REPLACEMENT_PASSWORD);
        $this->assertTrue(Hash::check(self::REPLACEMENT_PASSWORD, $user->fresh()->password));
        $this->assertSame(User::ROLE_ADMIN, $user->fresh()->role);
        $this->assertTrue($user->fresh()->hasRole(User::ROLE_ADMIN));
        $this->assertSame($securityMethod, $user->securityMethods()->sole()->getAttributes());
        $this->assertGuest();

        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
        $noticeJob = Queue::pushed(SendQueuedNotifications::class)->sole();
        $this->assertInstanceOf(PasswordChangedNotice::class, $noticeJob->notification);
        $this->assertInstanceOf(ShouldQueue::class, $noticeJob->notification);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $noticeJob->notification);
        $this->assertTrue($noticeJob->shouldBeEncrypted);
        $this->assertSame($user->email, $noticeJob->notifiables->sole()->routeNotificationFor('mail'));
        $noticePayload = serialize($noticeJob->notification);
        $this->assertStringNotContainsString($token, $noticePayload);
        $this->assertStringNotContainsString(self::REPLACEMENT_PASSWORD, $noticePayload);

        $this->post('/admin/login', ['email' => $user->email, 'password' => self::REPLACEMENT_PASSWORD])
            ->assertRedirect(route('mfa.show'));
        $this->assertGuest();
    }

    public function test_database_queue_encrypts_the_persisted_recovery_command(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.connection' => null]);
        Notification::fake();
        $email = 'queued.recovery@example.test';

        $this->post('/forgot-password', ['email' => $email])->assertRedirect('/forgot-password');

        $job = DB::table('jobs')->sole();
        $this->assertStringNotContainsString($email, $job->payload);
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(SendPasswordRecoveryLink::class, $payload['data']['commandName']);

        $command = app(Encrypter::class)->decrypt($payload['data']['command']);
        $this->assertIsString($command);
        $this->assertStringContainsString(SendPasswordRecoveryLink::class, $command);
        $this->assertStringContainsString($email, $command);
        Notification::assertNothingSent();
    }

    public function test_password_reset_link_expires_after_fifteen_minutes(): void
    {
        Queue::fake();
        $user = User::factory()->create(['status' => 'active']);
        $token = Password::createToken($user);
        $this->travel(15)->minutes();
        $this->travel(1)->seconds();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => self::REPLACEMENT_PASSWORD,
            'password_confirmation' => self::REPLACEMENT_PASSWORD,
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'password' => $user->password]);
        Queue::assertNothingPushed();
    }
}
