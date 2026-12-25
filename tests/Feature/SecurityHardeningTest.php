<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\ActivityLog;
use App\Models\IpRule;
use App\Models\LoginAttempt;
use App\Models\PortalSessionRecord;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const FIREFOX_DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:124.0) Gecko/20100101 Firefox/124.0';

    private const CHROME_MOBILE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131.0.0.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'session.driver' => 'database',
            'session.connection' => null,
            'security.single_device_login' => true,
        ]);
    }

    public function test_public_request_reads_ip_and_maintenance_policies_without_schema_probes(): void
    {
        DB::enableQueryLog();

        try {
            $this->get('/')->assertOk();

            $policyQueries = collect(DB::getQueryLog())->filter(static function (array $query): bool {
                return str_contains($query['query'], 'ip_rules')
                    || str_contains($query['query'], 'god_setting_policies');
            });

            $this->assertCount(2, $policyQueries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_single_device_policy_immediately_invalidates_previous_session_and_records_device_telemetry(): void
    {
        $client = User::factory()->create(['role' => 'client', 'status' => 'active']);

        // Login Device 1
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/client/login', [
                'email' => $client->email,
                'password' => 'password',
            ], ['User-Agent' => self::FIREFOX_DESKTOP, 'CF-IPCountry' => 'US'])
            ->assertRedirect('/client');

        $device1Session = session()->getId();
        $this->withCredentials()->withCookie(config('session.cookie'), $device1Session);

        $firstRecord = PortalSessionRecord::query()->where('user_id', $client->id)->sole();
        $this->assertSame('203.0.113.10', $firstRecord->ip_address);
        $this->assertSame('Desktop', $firstRecord->device_name);
        $this->assertSame('Mozilla Firefox', $firstRecord->browser);
        $this->assertSame('Windows 10/11', $firstRecord->os);
        $this->assertSame('US', $firstRecord->country);
        $this->assertNotNull($firstRecord->created_at);

        // Device 1 can access portal & security page displays masked IP + metadata
        $this->get('/client')->assertOk();
        $this->get('/client/security')
            ->assertOk()
            ->assertSee('Desktop')
            ->assertSee('Firefox')
            ->assertSee('203.0.113.*')
            ->assertDontSee('203.0.113.10')
            ->assertSee('US')
            ->assertSee('Signed in');

        // Login Device 2 in fresh browser context
        $this->resetBrowserState();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->post('/client/login', [
                'email' => $client->email,
                'password' => 'password',
            ], ['User-Agent' => self::CHROME_MOBILE, 'CF-IPCountry' => 'GB'])
            ->assertRedirect('/client');

        $device2Session = session()->getId();
        $this->assertNotSame($device1Session, $device2Session);

        // Only Device 2 record remains active in DB
        $this->assertSame(1, PortalSessionRecord::query()->where('user_id', $client->id)->count());
        $secondRecord = PortalSessionRecord::query()->where('user_id', $client->id)->sole();
        $this->assertSame('198.51.100.42', $secondRecord->ip_address);
        $this->assertSame('Mobile', $secondRecord->device_name);
        $this->assertSame('Google Chrome', $secondRecord->browser);
        $this->assertSame('Android', $secondRecord->os);
        $this->assertSame('GB', $secondRecord->country);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $client->id,
            'event' => 'auth.session.replaced',
        ]);

        // Device 2 works; Device 1 is logged out immediately
        $this->withCredentials()->withCookie(config('session.cookie'), $device2Session)
            ->get('/client')->assertOk();

        $this->resetBrowserState($device1Session);
        $this->get('/client')->assertRedirect('/client/login');
        $this->assertGuest();
    }

    public function test_admin_can_view_and_terminate_user_active_sessions_with_role_boundaries(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        // Staff signs in on a browser
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->post('/admin/login', [
                'email' => $staff->email,
                'password' => 'password',
            ], ['User-Agent' => self::CHROME_MOBILE, 'CF-IPCountry' => 'CA'])
            ->assertRedirect('/admin/dashboard');

        $staffCookie = session()->getId();
        $staffRecord = PortalSessionRecord::query()->where('user_id', $staff->id)->sole();

        // Viewer cannot terminate or view access review
        $this->resetBrowserState();
        $this->actingAsInPortal($viewer)
            ->post(route('admin.staff.sessions.terminate', ['user' => $staff->id, 'sessionRecord' => $staffRecord->id]))
            ->assertForbidden();

        // Admin cannot terminate Super Admin session
        $this->actingAsWithMfa($superAdmin);
        $superRecord = PortalSessionRecord::query()->where('user_id', $superAdmin->id)->sole();
        $this->resetBrowserState();
        $this->actingAsWithMfa($admin)
            ->post(route('admin.staff.sessions.terminate', ['user' => $superAdmin->id, 'sessionRecord' => $superRecord->id]))
            ->assertForbidden();

        // Admin views staff access-review with session IP & terminates it
        $this->get(route('admin.staff.access-review', $staff))
            ->assertOk()
            ->assertSee('198.51.100.77')
            ->assertSee('Mobile')
            ->assertSee('CA');

        $this->post(route('admin.staff.sessions.terminate', ['user' => $staff->id, 'sessionRecord' => $staffRecord->id]))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('portal_session_records', ['id' => $staffRecord->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'staff.session.terminated']);

        // Staff session is terminated immediately
        $this->resetBrowserState($staffCookie);
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest();

        // Test terminate-all as well
        $this->resetBrowserState();
        $this->post('/admin/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect('/admin/dashboard');
        $staffCookie2 = session()->getId();

        $this->resetBrowserState();
        $this->actingAsWithMfa($admin)
            ->post(route('admin.staff.sessions.terminate-all', $staff))
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', ['event' => 'staff.sessions.terminated_all']);
        $this->resetBrowserState($staffCookie2);
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_login_attempts_history_suspicious_detection_and_ip_rules(): void
    {
        config([
            'security.suspicious_ip.window_minutes' => 10,
            'security.suspicious_ip.failure_threshold' => 4,
            'security.suspicious_ip.distinct_email_threshold' => 3,
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $attackerIp = '203.0.113.99';

        // Trigger credential stuffing / brute force failures from single IP
        foreach (['a@example.test', 'b@example.test', 'c@example.test'] as $targetEmail) {
            $this->resetBrowserState();
            $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
                ->post('/admin/login', [
                    'email' => $targetEmail,
                    'password' => 'WrongPassword123!',
                ], ['User-Agent' => self::FIREFOX_DESKTOP, 'CF-IPCountry' => 'DE'])
                ->assertRedirect('/admin/login');
        }

        $this->assertDatabaseCount('login_attempts', 3);
        $this->assertDatabaseHas('login_attempts', [
            'ip_address' => $attackerIp,
            'email' => 'c@example.test',
            'status' => LoginAttempt::STATUS_FAILURE,
            'failure_reason' => 'invalid_credentials',
            'device_name' => 'Desktop',
            'browser' => 'Mozilla Firefox',
            'os' => 'Windows 10/11',
            'country' => 'DE',
        ]);

        // Suspicious IP activity & operational alert triggered
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'security.suspicious_ip',
            'ip_address' => $attackerIp,
        ]);
        $this->assertDatabaseHas('operational_alerts', [
            'category' => 'security_ip',
            'status' => 'open',
        ]);

        // Admin views login history & blocks attacker CIDR
        $this->resetBrowserState();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->actingAsWithMfa($admin);

        // Cannot block own IP
        $this->from(route('admin.logs.login-history'))
            ->post(route('admin.security.ip-rules.store'), [
                'ip_address' => '127.0.0.1',
                'rule_type' => IpRule::TYPE_BLOCK,
                'scope' => IpRule::SCOPE_ALL,
            ])
            ->assertSessionHasErrors('ip_address');

        // Block attacker CIDR
        $this->post(route('admin.security.ip-rules.store'), [
            'ip_address' => '203.0.113.0/24',
            'rule_type' => IpRule::TYPE_BLOCK,
            'scope' => IpRule::SCOPE_ALL,
            'reason' => 'Credential stuffing burst',
        ])->assertRedirect();

        $this->get(route('admin.logs.login-history'))
            ->assertOk()
            ->assertSee($attackerIp)
            ->assertSee('203.0.113.0/24');

        // Attacker IP is blocked across all endpoints
        $this->resetBrowserState();
        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->get('/')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertForbidden();

        $this->assertDatabaseHas('login_attempts', [
            'ip_address' => $attackerIp,
            'status' => LoginAttempt::STATUS_BLOCKED,
            'failure_reason' => 'ip_blocked',
        ]);

        // Optional admin IP allowlist enforcement
        config(['security.admin_ip_allowlist' => ['198.51.100.0/24']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
            ->get('/admin/login')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->get('/admin/login')->assertOk();
    }

    public function test_security_headers_are_applied_to_public_auth_and_admin_responses(): void
    {
        $publicResponse = $this->get('/contact')->assertOk();
        foreach (['X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy', 'Content-Security-Policy'] as $header) {
            $publicResponse->assertHeader($header);
        }
        $publicResponse->assertHeader('X-Frame-Options', 'DENY');
        $publicResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $publicResponse->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", (string) $publicResponse->headers->get('Content-Security-Policy'));

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $adminResponse = $this->actingAsWithMfa($admin)->get('/admin/dashboard')->assertOk();
        $adminResponse->assertHeader('X-Frame-Options', 'DENY');
        $adminResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $adminResponse->assertHeader('Content-Security-Policy');
    }

    public function test_public_forms_reauth_and_password_update_endpoints_are_rate_limited(): void
    {
        config(['security.rate_limits.public_forms_per_minute' => 2]);

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/subscribe', ['email' => "sub{$i}@example.test"])->assertOk();
        }
        $this->postJson('/subscribe', ['email' => 'sub2@example.test'])->assertStatus(429);

        config(['security.rate_limits.admin_reauth_per_minute' => 2]);
        $owner = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
            'is_designated_owner' => true,
            'password' => Hash::make('OwnerPassphrase!12345'),
        ]);
        $this->actingAsWithMfa($owner);

        $this->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'wrong'])->assertStatus(422);
        $this->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'wrong'])->assertStatus(422);
        $this->postJson(route('admin.god-settings.reauth.verify'), ['password' => 'wrong'])->assertStatus(429);

        config(['security.rate_limits.password_update_per_minute' => 2]);
        for ($i = 0; $i < 2; $i++) {
            $this->patchJson(route('admin.profile.password'), [
                'current_password' => 'wrong',
                'password' => 'NewValidPassphrase!1234',
                'password_confirmation' => 'NewValidPassphrase!1234',
            ])->assertStatus(422);
        }
        $this->patchJson(route('admin.profile.password'), [
            'current_password' => 'wrong',
            'password' => 'NewValidPassphrase!1234',
            'password_confirmation' => 'NewValidPassphrase!1234',
        ])->assertStatus(429);
    }

    public function test_mass_assignment_password_policy_file_download_headers_and_entity_verification(): void
    {
        // Mass assignment protection on sensitive User attributes
        $created = User::create([
            'name' => 'Regular Client',
            'email' => 'mass.assign@example.test',
            'password' => Hash::make('StrongPassphrase!123'),
            'role' => 'client',
            'status' => 'active',
            'is_designated_owner' => true,
            'last_login_at' => now(),
            'last_login_ip' => '1.2.3.4',
        ]);
        $created->refresh();
        $this->assertFalse((bool) $created->is_designated_owner);
        $this->assertNull($created->last_login_at);
        $this->assertNull($created->last_login_ip);

        // Password update requires >= 15 characters
        $staff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsInPortal($staff)
            ->from(route('admin.profile'))
            ->patch(route('admin.profile.password'), [
                'current_password' => 'password',
                'password' => 'Short12345!',
                'password_confirmation' => 'Short12345!',
            ])
            ->assertSessionHasErrors('password');

        // Upload requires an existing entity in the workspace; download sanitizes Content-Disposition
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $cleanPdf = UploadedFile::fake()->createWithContent('evil";filename="x.exe.pdf', "%PDF-1.4\n%Safe payload\n%%EOF");

        $this->post(route('admin.files.upload'), [
            'entity_type' => 'document',
            'entity_id' => (string) Str::uuid(),
            'file' => $cleanPdf,
        ])->assertNotFound();

        $docId = app(\App\Services\DocumentService::class)->createDocument($admin, 'Security Runbook', '<p>Test</p>')->id;

        $this->post(route('admin.files.upload'), [
            'entity_type' => 'document',
            'entity_id' => $docId,
            'file' => $cleanPdf,
        ])->assertRedirect();

        $stored = DB::table('workspace_files')->where('entity_id', $docId)->first();
        $this->assertNotNull($stored);

        $download = $this->get(route('admin.files.download', $stored->id))->assertOk();
        $disposition = (string) $download->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment; filename="', $disposition);
        $this->assertStringContainsString("filename*=UTF-8''", $disposition);
        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $disposition);

        // Dynamic site config drives public contact view
        config([
            'site.contact_email' => 'security-test@example.test',
            'site.contact_phone' => '+1 (555) 010-2020',
        ]);
        $this->get('/contact')
            ->assertOk()
            ->assertSee('security-test@example.test')
            ->assertSee('+1 (555) 010-2020');
    }

    private function resetBrowserState(?string $sessionId = null): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($sessionId);
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }
}
