<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_active_accounts_receive_a_link_with_the_same_public_response(): void
    {
        Notification::fake();
        config(['app.url' => 'https://workspace.example']);
        $verified = User::factory()->create(['status' => 'active']);
        $unverified = User::factory()->unverified()->create(['status' => 'active']);
        $suspended = User::factory()->create(['status' => 'suspended']);

        $verifiedResult = $this->post('/forgot-password', ['email' => $verified->email]);
        $verifiedResult->assertRedirect('/forgot-password');
        $message = session('success');
        $this->assertNotEmpty($message);

        foreach ([$unverified->email, $suspended->email, 'unknown@example.test'] as $email) {
            $this->post('/forgot-password', ['email' => $email])
                ->assertRedirect('/forgot-password')
                ->assertSessionHas('success', $message);
        }

        Notification::assertCount(1);
        Notification::assertSentTo($verified, ResetPassword::class, function (ResetPassword $notice) use ($verified) {
            $url = $notice->toMail($verified)->actionUrl;

            return str_starts_with($url, 'https://workspace.example/reset-password/');
        });
    }

    public function test_password_reset_link_can_only_change_the_password_once(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $token = Password::createToken($user);

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Set a new password');

        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Correct orange paper lantern',
            'password_confirmation' => 'Correct orange paper lantern',
        ];

        $this->post('/reset-password', $payload)->assertSessionHas('success');
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertSame(User::ROLE_ADMIN, $user->fresh()->role);
        $this->assertGuest();

        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_password_reset_link_expires_after_fifteen_minutes(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = Password::createToken($user);
        $this->travel(15)->minutes();
        $this->travel(1)->seconds();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Correct orange paper lantern',
            'password_confirmation' => 'Correct orange paper lantern',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'password' => $user->password]);
    }
}
