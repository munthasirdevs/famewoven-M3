<?php

namespace Tests\Feature;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Models\ActivityLog;
use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\OnboardingRequest;
use App\Models\StrategyCall;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Example password for staff management tests';

    private const UPDATED_PASSWORD = 'Example password after the profile change';

    private User $superAdmin;

    private User $admin;

    private User $editor;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'name' => 'Root Super Admin',
            'email' => 'super.admin@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_SUPER_ADMIN,
            'status' => 'active',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'System Admin',
            'email' => 'system.admin@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ]);

        $this->editor = User::factory()->create([
            'name' => 'Operations Editor',
            'email' => 'operations.editor@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_EDITOR,
            'status' => 'active',
        ]);

        $this->viewer = User::factory()->create([
            'name' => 'Metrics Viewer',
            'email' => 'metrics.viewer@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_VIEWER,
            'status' => 'active',
        ]);
    }

    public function test_guest_is_redirected_to_login_when_accessing_admin(): void
    {
        $response = $this->get(route('admin.dashboard'));
        $response->assertRedirect(route('admin.login'));
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Command Center');
        $response->assertSee('System Admin');
    }

    public function test_strategy_calls_listing_and_filtering(): void
    {
        StrategyCall::create([
            'name' => 'Bruce Wayne',
            'email' => 'bruce@waynecorp.com',
            'phone' => '+15550199',
            'company_name' => 'Wayne Enterprises',
            'budget' => '$50,000+',
            'goal' => 'Enterprise brand lift',
            'details' => 'Scale global digital influence.',
            'status' => 'pending',
        ]);

        $response = $this->actingAsInPortal($this->editor)->get(route('admin.strategy-calls.index'));

        $response->assertStatus(200);
        $response->assertSee('Bruce Wayne');
        $response->assertSee('Wayne Enterprises');
    }

    public function test_strategy_call_detail_and_status_update(): void
    {
        $call = StrategyCall::create([
            'name' => 'Diana Prince',
            'email' => 'diana@themyscira.gov',
            'phone' => '+15550188',
            'company_name' => 'Themyscira Global',
            'budget' => '$25k - $50k',
            'goal' => 'Cultural Awareness',
            'details' => 'Expanding ethical trade initiatives.',
            'status' => 'pending',
        ]);

        $detailResponse = $this->actingAsInPortal($this->editor)->get(route('admin.strategy-calls.show', $call));
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('Diana Prince');

        $updateResponse = $this->actingAsInPortal($this->editor)->patch(route('admin.strategy-calls.update', $call), [
            'status' => 'reviewed',
            'notes' => 'Scheduled initial discovery call for next Tuesday.',
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('strategy_calls', [
            'id' => $call->id,
            'status' => 'reviewed',
            'notes' => 'Scheduled initial discovery call for next Tuesday.',
        ]);
    }

    public function test_strategy_call_csv_export_allowed_for_admin_forbidden_for_viewer(): void
    {
        StrategyCall::create([
            'name' => 'Clark Kent',
            'email' => 'clark@dailyplanet.com',
            'phone' => '+15550177',
            'company_name' => 'Daily Planet',
            'budget' => '$10k - $25k',
            'goal' => 'Media Distribution',
            'details' => 'Metropolis news portal campaign.',
            'status' => 'pending',
        ]);

        // Admin gets CSV
        $adminResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.strategy-calls.export'));
        $adminResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $adminResponse->headers->get('Content-Type') ?? '');

        // Viewer is forbidden (403)
        $viewerResponse = $this->actingAsInPortal($this->viewer)->get(route('admin.strategy-calls.export'));
        $viewerResponse->assertStatus(403);
    }

    public function test_creator_applications_listing_and_status_update(): void
    {
        $creator = CreatorApplication::create([
            'name' => 'Peter Parker',
            'email' => 'peter@spidey.nyc',
            'platform' => 'Instagram',
            'handle' => '@spidey_daily',
            'audience_size' => '250K',
            'niche' => 'Photography & Tech',
            'status' => 'pending',
        ]);

        $listResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.creators.index'));
        $listResponse->assertStatus(200);
        $listResponse->assertSee('Peter Parker');
        $listResponse->assertSee('@spidey_daily');

        $updateResponse = $this->actingAsWithMfa($this->admin)->patch(route('admin.creators.update', $creator), [
            'status' => 'accepted',
            'notes' => 'Verified engagement rate at 6.8%. Onboarding packet dispatched.',
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('creator_applications', [
            'id' => $creator->id,
            'status' => 'accepted',
            'notes' => 'Verified engagement rate at 6.8%. Onboarding packet dispatched.',
        ]);
    }

    public function test_creator_applications_csv_export(): void
    {
        CreatorApplication::create([
            'name' => 'Tony Stark',
            'email' => 'tony@stark.io',
            'platform' => 'YouTube',
            'handle' => 'stark_tech',
            'audience_size' => '5M+',
            'niche' => 'Engineering',
            'status' => 'accepted',
        ]);

        $response = $this->actingAsWithMfa($this->superAdmin)->get(route('admin.creators.export'));
        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type') ?? '');
    }

    public function test_subscribers_management_and_toggle(): void
    {
        $subscriber = NewsletterSubscription::create([
            'email' => 'subscriber@enterprise.com',
            'source' => 'footer',
            'status' => 'subscribed',
            'ip_address' => '127.0.0.1',
        ]);

        $listResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.subscribers.index'));
        $listResponse->assertStatus(200);
        $listResponse->assertSee('subscriber@enterprise.com');

        // Toggle to unsubscribed
        $toggleResponse = $this->actingAsInPortal($this->editor)->patch(route('admin.subscribers.toggle', $subscriber));
        $toggleResponse->assertRedirect();
        $this->assertDatabaseHas('newsletter_subscriptions', [
            'id' => $subscriber->id,
            'status' => 'unsubscribed',
        ]);

        // Admin can export subscribers
        $exportResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.subscribers.export'));
        $exportResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $exportResponse->headers->get('Content-Type') ?? '');

        // Admin can delete subscriber
        $deleteResponse = $this->actingAsWithMfa($this->admin)->delete(route('admin.subscribers.destroy', $subscriber));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('newsletter_subscriptions', [
            'id' => $subscriber->id,
        ]);
    }

    public function test_activity_logs_viewing_and_filtering(): void
    {
        ActivityLog::create([
            'user_id' => $this->admin->id,
            'event' => 'admin.test_action',
            'description' => 'Admin performed a test audit action',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit Browser',
        ]);

        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.logs.activity'));
        $response->assertStatus(200);
        $response->assertSee('Activity Audit Trail');
        $response->assertSee('admin.test_action');
    }

    public function test_system_logs_accessible_to_admin_and_forbidden_to_viewer(): void
    {
        $adminResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.logs.system'));
        $adminResponse->assertStatus(200);
        $adminResponse->assertSee('Laravel Log Stream');

        $viewerResponse = $this->actingAsInPortal($this->viewer)->get(route('admin.logs.system'));
        $viewerResponse->assertStatus(403);
    }

    public function test_user_management_restricted_to_admins(): void
    {
        // Editor gets 403
        $editorResponse = $this->actingAsInPortal($this->editor)->get(route('admin.users.index'));
        $editorResponse->assertStatus(403);

        // Viewer gets 403
        $viewerResponse = $this->actingAsInPortal($this->viewer)->get(route('admin.users.index'));
        $viewerResponse->assertStatus(403);

        // Super Admin gets 200
        $superResponse = $this->actingAsWithMfa($this->superAdmin)->get(route('admin.users.index'));
        $superResponse->assertStatus(200);
        $superResponse->assertSee('Staff Governance & Roles');
    }

    public function test_super_admin_can_update_and_delete_verified_staff_user(): void
    {
        $staff = $this->editor;

        $updateResponse = $this->actingAsWithMfa($this->superAdmin)->patch(route('admin.users.update', $staff), [
            'name' => $staff->name,
            'role' => 'admin',
            'status' => 'suspended',
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'role' => 'admin',
            'status' => 'suspended',
        ]);

        $deleteResponse = $this->actingAsWithMfa($this->superAdmin)->delete(route('admin.users.destroy', $staff));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('users', [
            'id' => $staff->id,
        ]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $response = $this->actingAsWithMfa($this->superAdmin)->delete(route('admin.users.destroy', $this->superAdmin));

        $response->assertRedirect();
        $response->assertSessionHas('error', 'You cannot delete your own administrative account.');
        $this->assertDatabaseHas('users', [
            'id' => $this->superAdmin->id,
        ]);
    }

    public function test_user_can_update_profile_and_password(): void
    {
        $profileResponse = $this->actingAsInPortal($this->editor)->patch(route('admin.profile.update'), [
            'name' => 'Updated Operations Lead',
            'email' => 'operations.lead@example.test',
        ]);

        $profileResponse->assertRedirect();
        $this->assertDatabaseHas('users', [
            'id' => $this->editor->id,
            'name' => 'Updated Operations Lead',
            'email' => 'operations.lead@example.test',
        ]);

        $passwordResponse = $this->actingAsInPortal($this->editor->fresh())->patch(route('admin.profile.password'), [
            'current_password' => self::PASSWORD,
            'password' => self::UPDATED_PASSWORD,
            'password_confirmation' => self::UPDATED_PASSWORD,
        ]);

        $passwordResponse->assertRedirect();
        $this->editor->refresh();
        $this->assertTrue(Hash::check(self::UPDATED_PASSWORD, $this->editor->password));
    }

    public function test_manual_records_join_the_public_intake_lists(): void
    {
        Notification::fake();
        $client = [
            'name' => 'Website prospect',
            'company_name' => 'Example Brand',
            'email' => 'website-client@example.test',
            'phone' => '+1 555 0100',
            'goal' => 'new-launch',
            'budget' => 'Not Sure Yet',
            'details' => 'Planning a new creator campaign.',
        ];
        $creator = [
            'name' => 'Website creator',
            'email' => 'website-creator@example.test',
            'handle' => '@website',
            'follower_count' => 20000,
            'preferred_contact' => 'Email',
        ];

        $this->postJson(route('contact.store'), $client)->assertOk();
        $this->postJson(route('creators.store'), $creator)->assertOk();
        $this->postJson(route('newsletter.store'), ['email' => 'website-subscriber@example.test'])->assertOk();

        $this->actingAsInPortal($this->editor);

        $this->post(route('admin.strategy-calls.store'), [
            'name' => 'Manual prospect', 'email' => 'manual-client@example.test', 'status' => 'closed',
        ] + $client)->assertRedirect(route('admin.strategy-calls.index'));
        $this->post(route('admin.creators.store'), [
            'name' => 'Manual creator', 'email' => 'manual-creator@example.test', 'handle' => '@manual', 'status' => 'active',
        ] + $creator)->assertRedirect(route('admin.creators.index'));
        $this->post(route('admin.subscribers.store'), [
            'email' => 'Manual-Subscriber@Example.Test', 'consent' => '1', 'ip_address' => '192.0.2.1',
        ])->assertRedirect(route('admin.subscribers.index'));

        $this->get(route('admin.strategy-calls.index'))->assertOk()->assertSeeText('Add client')
            ->assertSeeText('Website prospect')->assertSeeText('Manual prospect');
        $this->get(route('admin.creators.index'))->assertOk()->assertSeeText('Add creator')
            ->assertSeeText('Website creator')->assertSeeText('Manual creator');
        $this->get(route('admin.subscribers.index'))->assertOk()->assertSeeText('Add subscriber')
            ->assertSeeText('website-subscriber@example.test')->assertSeeText('manual-subscriber@example.test');
        $this->assertDatabaseHas('strategy_calls', ['email' => 'manual-client@example.test', 'status' => 'pending']);
        $this->assertDatabaseHas('creator_applications', [
            'email' => 'manual-creator@example.test', 'status' => 'pending', 'audience_size' => '15k-75k', 'platform' => 'x',
        ]);
        $this->assertDatabaseHas('newsletter_subscriptions', [
            'email' => 'manual-subscriber@example.test', 'status' => 'subscribed', 'ip_address' => null,
        ]);
        $this->assertDatabaseCount('users', 4);
        Notification::assertNothingSent();
    }

    public function test_only_editors_and_admins_can_add_records_and_subscriber_consent_is_required(): void
    {
        $this->actingAsInPortal($this->viewer);

        foreach (['strategy-calls', 'creators', 'subscribers'] as $area) {
            $this->post(route("admin.{$area}.store"))->assertForbidden();
        }
        $this->get(route('admin.strategy-calls.index'))->assertOk()->assertDontSeeText('Add client');
        $this->get(route('admin.creators.index'))->assertOk()->assertDontSeeText('Add creator');
        $this->get(route('admin.subscribers.index'))->assertOk()->assertDontSeeText('Add subscriber');

        $this->actingAsInPortal($this->editor);
        $this->postJson(route('admin.subscribers.store'), ['email' => 'opt-out@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->assertDatabaseCount('newsletter_subscriptions', 0);

        $this->postJson(route('newsletter.store'), ['email' => 'opt-out@example.test'])->assertOk();
        $subscriber = NewsletterSubscription::query()->sole();
        $this->patch(route('admin.subscribers.toggle', $subscriber))->assertRedirect();
        $this->postJson(route('admin.subscribers.store'), ['email' => 'OPT-OUT@example.test', 'consent' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseHas('newsletter_subscriptions', ['email' => 'opt-out@example.test', 'status' => 'unsubscribed']);
    }

    public function test_portal_signups_are_visible_with_the_existing_access_permissions(): void
    {
        Notification::fake();

        $portalHistoryRoutes = [
            'admin.strategy-calls.access' => Portal::Client,
            'admin.strategy-calls.partner-access' => Portal::Partner,
            'admin.creators.access' => Portal::Influencer,
        ];
        foreach ($portalHistoryRoutes as $portal) {
            $this->post(route($portal->routeName('signup.submit')), [
                'name' => ucfirst($portal->value).' portal applicant',
                'email' => $portal->value.'-portal@example.test',
            ])->assertRedirect()->assertSessionDoesntHaveErrors();
        }

        $this->actingAsInPortal($this->editor);
        foreach (array_keys($portalHistoryRoutes) as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->actingAsWithMfa($this->admin)->get(route('admin.strategy-calls.index'))->assertOk()
            ->assertSee(route('admin.strategy-calls.access'))->assertSee(route('admin.strategy-calls.partner-access'));
        $this->get(route('admin.creators.index'))->assertOk()->assertSee(route('admin.creators.access'));

        foreach ($portalHistoryRoutes as $route => $portal) {
            $history = $this->get(route($route))->assertOk()
                ->assertSeeText(ucfirst($portal->value).' portal applicant')->assertSeeText('Pending verification')
                ->assertSee(route('admin.onboarding.index', ['portal' => $portal->value]));
            foreach (array_diff(array_keys($portalHistoryRoutes), [$route]) as $otherRoute) {
                $history->assertDontSeeText(ucfirst($portalHistoryRoutes[$otherRoute]->value).' portal applicant');
            }
        }

        OnboardingRequest::query()->update(['status' => OnboardingStatus::PendingApproval->value, 'verified_at' => now()]);
        $this->get(route('admin.onboarding.index', ['portal' => 'partner']))->assertOk()
            ->assertSeeText('Partner portal applicant')->assertDontSeeText('Client portal applicant')
            ->assertDontSeeText('Influencer portal applicant');
    }

    public function test_forms_and_telemetry_navigation_contains_the_three_intake_lists(): void
    {
        $response = $this->actingAsInPortal($this->viewer)->get(route('admin.strategy-calls.index'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $labels = (new DOMXPath($document))->query(
            '//nav//p[normalize-space(.)="Forms & Telemetry"]/following-sibling::ul[1]/li/a/span[@class="fw-nav-label"]'
        );

        $this->assertSame(['Creators', 'Clients', 'Subscribers'], array_map(
            static fn ($label) => trim($label->textContent), iterator_to_array($labels)
        ));
    }
}
