<?php

namespace Tests\Feature;

use App\Models\CreatorApplication;
use App\Models\GodSettingPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreatorWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function fields(): array
    {
        return [
            'name' => 'Creator', 'email' => 'other@example.test', 'preferred_contact' => 'Email',
            'handle' => '@tester', 'follower_count' => 1024, 'rate_currency' => 'USD',
            'rate_thread' => '8234.67', 'rate_repost' => '0', 'rate_quote_post' => '',
        ];
    }

    public function test_creator_can_edit_only_their_own_rates_and_preserve_zero_and_blank(): void
    {
        $creator = User::factory()->create(['status' => 'active', 'role' => 'influencer']);
        $fields = $this->fields();
        $unrelated = CreatorApplication::create(array_merge($fields, [
            'email' => $creator->email, 'platform' => 'x', 'niche' => 'Business',
            'audience_size' => 'Under 3k', 'handle' => '@unrelated', 'rate_quote_post' => null,
        ]));
        $this->post('/influencer/login', ['email' => $creator->email, 'password' => 'password'])->assertRedirect('/influencer');
        $this->get('/influencer')->assertOk()->assertDontSee('@unrelated')->assertSee('Creator dashboard');
        $this->patch('/influencer/profile', $fields + ['id' => $unrelated->id, 'status' => 'active'])
            ->assertSessionHasNoErrors()->assertRedirect('/influencer');
        $this->assertDatabaseHas('creator_applications', [
            'email' => $creator->email, 'rate_thread' => 8234.67, 'rate_quote_post' => null,
            'rate_repost' => 0, 'handle' => '@tester', 'status' => 'pending',
        ]);
        $this->get('/influencer')->assertOk()->assertSee('8234.67')->assertSee('@tester')->assertDontSee('@unrelated');
        $this->patchJson('/influencer/profile', ['rate_thread' => '3.777', 'rate_repost' => '-5'] + $fields)
            ->assertUnprocessable()->assertJsonValidationErrors(['rate_thread', 'rate_repost']);
        $this->patch('/influencer/profile', ['rate_thread' => ''] + $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('creator_applications', ['handle' => '@tester', 'rate_thread' => null]);
        $this->assertDatabaseCount('creator_applications', 2);
        $this->assertSame('@unrelated', $unrelated->fresh()->handle);
        $this->post('/influencer/logout');
        $client = User::factory()->create(['status' => 'active', 'role' => 'client']);
        $this->post('/client/login', ['email' => $client->email, 'password' => 'password'])->assertRedirect('/client');
        $this->patch('/influencer/profile', $fields)->assertForbidden();
    }

    public function test_signup_cannot_attach_an_unrelated_or_replayed_application(): void
    {
        $fields = $this->fields() + ['submission_id' => (string) Str::uuid()];
        $this->postJson('/collaboration/creator', $fields)->assertOk();
        $this->post('/influencer/signup', ['email' => 'different@example.test', 'name' => 'Different'])->assertRedirect();
        $this->flushSession();
        $this->postJson('/collaboration/creator', $fields)->assertOk();
        $this->post('/influencer/signup', $fields)->assertRedirect();
        $this->assertDatabaseCount('creator_profiles', 0);
    }

    public function test_google_login_requires_explicit_god_mode_opt_in_and_stays_off_when_paused(): void
    {
        config([
            'services.google.enabled' => true, 'services.google.client_id' => 'fixture',
            'services.google.client_secret' => 'fixture',
            'services.google.redirect' => rtrim(config('app.url'), '/').'/auth/google/callback',
        ]);
        foreach (['client', 'partner', 'influencer', 'admin'] as $portal) {
            $this->get("/$portal/login")->assertOk()->assertDontSee('Sign in with Google')->assertSee('name="password"', false);
            $this->get("/auth/google/$portal/redirect")->assertNotFound();
        }
        $admin = User::factory()->create(['status' => 'active', 'role' => 'admin']);
        $this->actingAsWithMfa($admin)->patch('/admin/god-mode', ['page' => 'google', 'state' => 'on'])->assertRedirect(route('admin.god-mode.index').'#control-google');
        $this->get('/admin/god-mode')->assertSee('Google sign-in is on');
        $this->post('/admin/logout');
        $this->get('/influencer/login')->assertSee('Sign in with Google');
        $this->actingAsWithMfa($admin)->patch('/admin/god-mode', ['page' => 'google', 'state' => 'off'])->assertRedirect();
        $this->patch('/admin/god-mode', ['page' => 'master', 'state' => 'off'])->assertRedirect();
        $this->post('/admin/logout');
        $this->get('/influencer/login')->assertDontSee('Sign in with Google');
        $this->get('/auth/google/influencer/redirect')->assertNotFound();
        $staff = User::factory()->create(['status' => 'active', 'role' => 'staff']);
        $this->actingAsWithMfa($staff)->patch('/admin/god-mode', ['page' => 'google', 'state' => 'on'])->assertForbidden();
        $this->assertFalse(json_decode(GodSettingPolicy::where('policy_key', 'page_availability')->value('value'), true)['google_sign_in']);
    }
}
