<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnterpriseAccountStatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_staff_can_sign_in(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);

        $this->post(route('admin.login.submit'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    #[DataProvider('inactiveStatuses')]
    public function test_inactive_staff_sign_in_uses_the_same_error_as_an_incorrect_password(string $status): void
    {
        $activeUser = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);
        $inactiveUser = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => $status,
        ]);

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $activeUser->email,
            'password' => 'a deliberately incorrect password',
        ])->assertRedirect(route('admin.login'))->assertSessionHasErrors('email');
        $genericError = session('errors')->first('email');

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $inactiveUser->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.login'))->assertSessionHasErrors(['email' => $genericError]);

        $this->assertGuest();
        $this->assertNull($inactiveUser->refresh()->last_login_at);
        $this->assertDatabaseMissing('activity_logs', [
            'user_id' => $inactiveUser->id,
            'event' => 'auth.login',
        ]);
    }

    #[DataProvider('inactiveStatuses')]
    public function test_an_inactive_staff_session_cannot_open_an_admin_page(string $status): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => $status,
        ]);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));

        $this->assertGuest();
    }

    public function test_staff_status_control_can_suspend_and_reactivate_an_active_account(): void
    {
        $administrator = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
        ]);
        $staff = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);
        $updateRoute = route('admin.users.update', $staff);

        $this->actingAsWithMfa($administrator)->from(route('admin.users.index'))->patch($updateRoute, [
            'role' => User::ROLE_EDITOR,
            'status' => 'suspended',
        ])->assertRedirect(route('admin.users.index'))->assertSessionDoesntHaveErrors();
        $this->assertSame('suspended', $staff->refresh()->status);

        $this->from(route('admin.users.index'))->patch($updateRoute, [
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ])->assertRedirect(route('admin.users.index'))->assertSessionDoesntHaveErrors();
        $this->assertSame('active', $staff->refresh()->status);
    }

    #[DataProvider('statusesOutsideStaffControl')]
    public function test_staff_status_control_cannot_activate_an_account_in_another_lifecycle(string $status): void
    {
        $administrator = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
        ]);
        $staff = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => $status,
        ]);

        $this->actingAsWithMfa($administrator)->from(route('admin.users.index'))->patch(route('admin.users.update', $staff), [
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasErrors('status');

        $this->assertSame($status, $staff->refresh()->status);
    }

    #[DataProvider('statusesOutsideStaffControl')]
    public function test_staff_records_can_be_edited_while_preserving_account_lifecycle(string $status): void
    {
        $administrator = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
        ]);
        $staff = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'status' => $status,
        ]);

        $this->actingAsWithMfa($administrator)->from(route('admin.users.index'))->patch(route('admin.users.update', $staff), [
            'name' => 'Updated Staff Name',
            'role' => User::ROLE_VIEWER,
            'status' => $status,
        ])->assertRedirect(route('admin.users.index'))->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'name' => 'Updated Staff Name',
            'role' => User::ROLE_VIEWER,
            'status' => $status,
        ]);
    }

    public static function inactiveStatuses(): array
    {
        return self::statusesOutsideStaffControl() + ['suspended' => ['suspended']];
    }

    public static function statusesOutsideStaffControl(): array
    {
        return [
            'invited' => ['invited'],
            'awaiting verification' => ['awaiting_verification'],
            'closed' => ['closed'],
        ];
    }
}
