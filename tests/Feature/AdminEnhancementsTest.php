<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\CreatorApplication;
use App\Models\LoginAttempt;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_view_and_remove_profile_avatar(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        $file = UploadedFile::fake()->createWithContent(
            'avatar.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );

        $this->actingAsWithMfa($admin)
            ->post(route('admin.profile.avatar.update'), ['avatar' => $file])
            ->assertRedirect();

        $admin->refresh();
        $this->assertNotNull($admin->avatar_path);
        Storage::disk('local')->assertExists($admin->avatar_path);

        $this->get(route('admin.profile.avatar.show', $admin))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($admin->avatarUrl(), false);

        $oldPath = $admin->avatar_path;
        $this->delete(route('admin.profile.avatar.destroy'))->assertRedirect();

        $this->assertNull($admin->fresh()->avatar_path);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_one_ip_login_lock_and_session_ip_binding_are_enforced(): void
    {
        $password = 'StrongAdminPassphrase!123';
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'password' => Hash::make($password),
        ]);

        // Lock account login to 203.0.113.10
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAsWithMfa($admin)
            ->patch(route('admin.profile.one-ip'), ['action' => 'lock_current'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('203.0.113.10', $admin->fresh()->allowed_login_ip);

        // Login from a different IP is blocked
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.44'])
            ->post('/admin/login', ['email' => $admin->email, 'password' => $password])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseHas('login_attempts', [
            'user_id' => $admin->id,
            'status' => LoginAttempt::STATUS_BLOCKED,
            'failure_reason' => 'one_ip_mismatch',
        ]);

        // Login from the bound IP succeeds
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/admin/login', ['email' => $admin->email, 'password' => $password])
            ->assertRedirect('/admin/dashboard');

        // Changing IP mid-session terminates the session under single_ip_session
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->get('/admin/dashboard')
            ->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_dashboard_uses_realtime_data_and_all_admin_pages_render_cleanly(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
            'is_designated_owner' => true,
        ]);

        StrategyCall::query()->create([
            'name' => 'Test Brand Lead',
            'email' => 'lead@brand.test',
            'company_name' => 'Acme Creator Co',
            'phone' => '+1 307 555 0100',
            'goal' => 'Launch creator campaign',
            'budget' => '$10k - $25k',
            'details' => 'Need 10 creators for launch week.',
            'status' => 'pending',
        ]);

        CreatorApplication::query()->create([
            'name' => 'Demo Creator',
            'email' => 'creator@example.test',
            'handle' => '@democreator',
            'platform' => 'X',
            'audience_size' => '25k',
            'niche' => 'Tech',
            'status' => 'pending',
        ]);

        VisitorTraffic::query()->create([
            'visitor_id' => 'vis-realtime-1',
            'method' => 'GET',
            'path' => '/',
            'url' => 'https://famewoven.test/',
            'traffic_classification' => VisitorTraffic::CLASS_HUMAN,
            'is_bot' => false,
            'source_category' => 'direct',
            'device_type' => 'desktop',
        ]);

        $this->actingAsWithMfa($superAdmin);

        $dashboard = $this->get(route('admin.dashboard'))->assertOk();
        $dashboard->assertSee('images/logo.webp', false);
        $dashboard->assertDontSee('fw-status-strip', false);
        $dashboard->assertSee('Acme Creator Co');
        $dashboard->assertSee('Demo Creator');
        $dashboard->assertSee('2 inquiries/creators', false);
        $dashboard->assertSee('1 verified visits', false);

        $metrics = $this->getJson(route('admin.dashboard.metrics'))->assertOk();
        $metrics->assertJsonStructure([
            'dashboardMode',
            'cards',
            'sparklines',
            'activityChart' => ['days', 'pipelineTotal', 'trafficTotal', 'pipelineLine', 'trafficLine'],
        ]);

        foreach ([
            'admin.work.index',
            'admin.sheets.index',
            'admin.forms.index',
            'admin.documents.index',
            'admin.invoices.index',
            'admin.finance.index',
            'admin.strategy-calls.index',
            'admin.creators.index',
            'admin.subscribers.index',
            'admin.traffic.index',
            'admin.traffic.visitors',
            'admin.logs.activity',
            'admin.logs.login-history',
            'admin.logs.system',
            'admin.users.index',
            'admin.staff.index',
            'admin.onboarding.index',
            'admin.notifications.index',
            'admin.settings.index',
            'admin.governance.runbook',
            'admin.profile',
            'admin.security',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }
}
