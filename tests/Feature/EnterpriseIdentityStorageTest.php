<?php

namespace Tests\Feature;

use App\Models\SecurityMethod;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnterpriseIdentityStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_identity_can_sign_in_to_each_approved_portal(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $workspaceId = Workspace::defaultId();
        $user->memberships()->create([
            'workspace_id' => $workspaceId,
            'role' => 'influencer',
        ]);
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->assertDatabaseHas('workspaces', ['id' => $workspaceId, 'slug' => Workspace::DEFAULT_SLUG]);
        $this->post('/client/login', $credentials)->assertRedirect('/client');
        $this->assertAuthenticatedAs($user);
        $this->get('/influencer')->assertOk();

        $this->post('/client/logout')->assertRedirect('/client/login');
        $this->post('/influencer/login', $credentials)->assertRedirect('/influencer');
        $this->assertAuthenticatedAs($user);
        $this->get('/client')->assertOk();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_membership_in_another_workspace_cannot_open_a_default_workspace_portal(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $otherWorkspace = Workspace::query()->create([
            'name' => 'Independent Workspace',
            'slug' => 'independent-workspace',
        ]);
        $user->memberships()->create([
            'workspace_id' => $otherWorkspace->id,
            'role' => 'influencer',
        ]);
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->post('/influencer/login', $credentials)
            ->assertRedirect('/influencer/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/client/login', $credentials)->assertRedirect('/client');
        $this->get('/influencer')->assertForbidden();
    }

    public function test_revoking_a_membership_takes_effect_on_the_next_protected_request(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $this->post('/client/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/client');
        $this->get('/client')->assertOk();

        $removed = $user->memberships()
            ->where('workspace_id', Workspace::defaultId())
            ->where('role', 'client')
            ->delete();

        $this->assertSame(1, $removed);
        $this->assertSame('client', $user->refresh()->role);
        $this->get('/client')->assertForbidden();
    }

    public function test_staff_directory_changes_preserve_other_memberships_and_the_account(): void
    {
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $workspaceId = Workspace::defaultId();
        $otherWorkspace = Workspace::query()->create([
            'name' => 'Independent Workspace',
            'slug' => 'independent-workspace',
        ]);
        $staff->memberships()->create(['workspace_id' => $workspaceId, 'role' => 'client']);
        $otherGrant = [
            'workspace_id' => $otherWorkspace->id,
            'user_id' => $staff->id,
            'role' => User::ROLE_EDITOR,
        ];
        $staff->memberships()->create($otherGrant);
        $directory = route('admin.users.index');

        $this->actingAsWithMfa($administrator)->from($directory)->patch(route('admin.users.update', $staff), [
            'role' => User::ROLE_VIEWER,
            'status' => 'active',
        ])->assertRedirect($directory)->assertSessionDoesntHaveErrors();

        $this->assertSame(
            ['client', User::ROLE_VIEWER],
            $staff->memberships()->where('workspace_id', $workspaceId)->orderBy('role')->pluck('role')->all()
        );
        $this->assertDatabaseHas('workspace_memberships', $otherGrant);

        $this->from($directory)->delete(route('admin.users.destroy', $staff))->assertRedirect($directory);

        $this->assertSame(['client'], $staff->memberships()->where('workspace_id', $workspaceId)->pluck('role')->all());
        $this->assertDatabaseHas('workspace_memberships', $otherGrant);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'email' => $staff->email, 'status' => 'active']);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->post('/client/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect('/client');
        $this->assertAuthenticatedAs($staff);
        $this->get('/client')->assertOk();
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_equal_passwords_are_hashed_independently_for_separate_accounts(): void
    {
        $password = 'An example password for an identity test';
        $firstUser = User::factory()->create(['password' => $password]);
        $secondUser = User::factory()->create(['password' => $password]);

        $firstHash = $firstUser->refresh()->getRawOriginal('password');
        $secondHash = $secondUser->refresh()->getRawOriginal('password');

        $this->assertNotSame($password, $firstHash);
        $this->assertNotSame($firstHash, $secondHash);
        $this->assertTrue(Hash::check($password, $firstHash));
        $this->assertTrue(Hash::check($password, $secondHash));
    }

    public function test_successful_sign_in_persists_a_session_for_the_account(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $user = User::factory()->create(['role' => 'client']);
        $userAgent = 'Enterprise identity acceptance test';

        $this->withHeader('User-Agent', $userAgent)
            ->post('/client/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/client');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('sessions', [
            'id' => session()->getId(),
            'user_id' => $user->id,
            'user_agent' => $userAgent,
        ]);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_security_method_storage_preserves_pending_binary_credentials(): void
    {
        $user = User::factory()->create();
        $credentialId = "credential\0\xf4";
        $publicKey = "key\0\x80";

        $method = SecurityMethod::query()->create([
            'user_id' => $user->id,
            'credential_id' => $credentialId,
            'public_key' => $publicKey,
        ])->refresh();

        $this->assertTrue($method->user->is($user));
        $this->assertSame($credentialId, $method->credential_id);
        $this->assertSame($publicKey, $method->public_key);
        $this->assertSame(hash('sha256', $credentialId), $method->credential_digest);
        $this->assertNull($method->verified_at);
        $this->assertNull($method->revoked_at);

        $serializedMethod = $method->toArray();
        foreach (['credential_digest', 'credential_id', 'public_key', 'sign_count'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $serializedMethod);
        }
    }
}
