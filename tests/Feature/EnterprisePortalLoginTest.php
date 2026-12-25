<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnterprisePortalLoginTest extends TestCase
{
    use RefreshDatabase;

    public static function portals(): array
    {
        return [
            'influencer' => ['influencer', 'influencer', 'Influencer'],
            'partner' => ['partner', 'business_partner', 'Business Partner'],
            'client' => ['client', 'client', 'Client'],
        ];
    }

    #[DataProvider('portals')]
    public function test_external_member_can_sign_in_at_their_portal(string $portal, string $role, string $label): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->get("/{$portal}")->assertRedirect("/{$portal}/login");
        $this->get("/{$portal}/login")->assertOk()->assertSee($label)->assertSee('/forgot-password');

        $this->post("/{$portal}/login", ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect("/{$portal}");

        $this->assertAuthenticatedAs($user);
        $this->get("/{$portal}")->assertOk();
        $this->post("/{$portal}/logout")->assertRedirect("/{$portal}/login");
        $this->assertGuest();
    }

    #[DataProvider('portals')]
    public function test_external_member_has_no_admin_access(string $portal, string $role, string $label): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->from('/admin/login')->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAsInPortal($user->fresh(), Portal::from($portal))->get("/{$portal}")->assertOk()->assertSee($label);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->getJson('/admin/traffic/visitors')->assertForbidden();
    }

    public function test_wrong_external_portal_does_not_authenticate_or_change_a_role(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->from('/partner/login')->post('/partner/login', ['email' => $client->email, 'password' => 'password'])
            ->assertRedirect('/partner/login')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame('client', $client->fresh()->role);
    }

    public function test_sign_in_resumes_an_admin_destination_from_the_admin_portal(): void
    {
        $staff = User::factory()->create();

        $this->get('/admin/profile')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect('/admin/profile');
    }

    public function test_guest_destination_from_a_different_portal_is_discarded(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->get('/admin/profile')->assertRedirect('/admin/login');
        $this->post('/client/login', ['email' => $client->email, 'password' => 'password'])
            ->assertRedirect('/client');
    }

    public function test_external_authentication_pages_are_excluded_from_visitor_tracking(): void
    {
        $this->get('/client/login')->assertOk();
        $this->get('/forgot-password?portal=client')->assertOk();
        $this->get('/reset-password/test-token?email=recipient@example.com')->assertOk();

        $this->assertDatabaseCount('visitor_traffic', 0);
    }
}
