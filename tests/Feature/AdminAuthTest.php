<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Example password for staff authentication tests';

    public function test_admin_login_page_renders_successfully(): void
    {
        $response = $this->get('/admin/login');
        $response->assertStatus(200);
        $response->assertSee('Command Center', false);
        $response->assertSee('Staff & Admin Access', false);
    }

    public function test_staff_can_login_with_valid_credentials(): void
    {
        $admin = User::create([
            'name' => 'Test Administrator',
            'email' => 'admin.login@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($admin);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'event' => 'auth.login',
        ]);
    }

    public function test_login_fails_with_invalid_password_and_logs_failure(): void
    {
        $admin = User::create([
            'name' => 'Test Administrator',
            'email' => 'admin.login@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'An intentionally incorrect fixture password',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'auth.failed',
        ]);
    }

    public function test_suspended_user_cannot_login(): void
    {
        $staff = User::create([
            'name' => 'Suspended Staff',
            'email' => 'suspended.staff@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_EDITOR,
            'status' => 'suspended',
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => $staff->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $user = User::create([
            'name' => 'Editor User',
            'email' => 'editor.logout@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post('/admin/logout');
        $response->assertRedirect('/admin/login');
        $this->assertGuest();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'event' => 'auth.logout',
        ]);
    }

    public function test_admin_login_has_no_forgot_password_system(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertDontSee('Forgot your password?')
            ->assertDontSee('/forgot-password');

        $this->get('/forgot-password?portal=admin')->assertNotFound();
        $this->post('/forgot-password', ['email' => 'admin.login@example.test', 'portal' => 'admin'])->assertNotFound();
        $this->get('/reset-password/example-token?portal=admin')->assertNotFound();
        $this->post('/reset-password', ['portal' => 'admin'])->assertNotFound();

        $this->get('/forgot-password')
            ->assertOk()
            ->assertDontSee(route('admin.login'));
    }
}
