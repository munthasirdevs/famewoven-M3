<?php

namespace Tests\Feature;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_pending_requests_are_grouped_and_read_per_administrator(): void
    {
        $this->freezeSecond();
        Notification::fake();
        Mail::fake();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $otherAdministrator = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $otherWorkspace = Workspace::query()->create(['name' => 'Independent notification workspace', 'slug' => 'notification-other-workspace']);
        $first = $this->requestFor('first');
        $second = $this->requestFor('second');
        $excluded = [
            $this->requestFor('resolved', ['status' => OnboardingStatus::Accepted]),
            $this->requestFor('unverified', ['verified_at' => null]),
            $this->requestFor('foreign', ['workspace_id' => $otherWorkspace->id]),
            $this->requestFor('mismatched-role', ['role' => 'business_partner']),
            $this->requestFor('mismatched-purpose', ['purpose' => 'CLIENT']),
        ];
        $unverifiedDigest = hash('sha256', 'Unverified notification fixture');
        $excluded[1]->forceFill(['token_digest' => $unverifiedDigest])->save();

        $this->actingAsWithMfa($administrator);
        $initial = $this->notifications('ready', 2, 2)->assertViewMissing('requests')->assertDontSee($unverifiedDigest);
        foreach ([$first, $second, ...$excluded] as $request) {
            $initial->assertDontSee($request->name)->assertDontSee($request->email);
        }
        $document = new DOMDocument;
        $document->loadHTML($initial->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertCount(1, $xpath->query('//*[@data-notification-group]'));
        $links = $xpath->query('//*[@data-notification-group]//a[@href="'.route('admin.onboarding.index').'"]/@href');
        $this->assertCount(1, $links);
        $list = $this->get($links->item(0)->nodeValue)->assertOk()->viewData('requests');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $list->pluck('id')->all());

        $read = route('admin.notifications.read');
        $index = route('admin.notifications.index');
        $markToken = $xpath->query('//*[@data-notification-group]//form[@method="POST" and @action="'.$read.'"]//input[@name="_token"]/@value');
        $this->assertCount(1, $markToken);
        $this->assertSame(session()->token(), $markToken->item(0)->nodeValue);
        $marked = $this->post($read, ['user_id' => $otherAdministrator->id, 'onboarding_request_id' => $excluded[2]->id])->assertRedirect($index);
        $this->assertTrue($marked->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($marked->headers->hasCacheControlDirective('private'));
        $this->post($read)->assertRedirect($index);
        $this->notifications('ready', 2, 0)->assertDontSee($read);
        foreach ([$first, $second] as $request) {
            $this->assertDatabaseHas('onboarding_request_reads', [
                'user_id' => $administrator->id,
                'onboarding_request_id' => $request->id,
                'review_generation' => 0,
            ]);
        }
        $this->assertDatabaseCount('onboarding_request_reads', 2);

        $this->actingAsWithMfa($otherAdministrator);
        $this->notifications('ready', 2, 2);
        $lateArrival = $this->requestFor('late-arrival', ['verified_at' => now()->subDay()]);
        $this->notifications('ready', 3, 3);

        $this->actingAsWithMfa($administrator);
        $this->notifications('ready', 3, 1);
        $this->post(route('admin.onboarding.deny', $lateArrival))->assertRedirect(route('admin.onboarding.index'));
        $this->assertSame(OnboardingStatus::Denied, $lateArrival->refresh()->status);
        $this->notifications('ready', 2, 0);
        $this->assertDatabaseCount('onboarding_request_reads', 2);
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_ineligible_roles_cannot_read_or_mark_the_notification_group(): void
    {
        Notification::fake();
        $this->requestFor('restricted');
        $index = route('admin.notifications.index');
        $read = route('admin.notifications.read');
        $review = route('admin.onboarding.index');
        $this->get($index)->assertRedirect(route('admin.login'));
        $this->post($read)->assertRedirect(route('admin.login'));

        $portals = [
            User::ROLE_EDITOR => Portal::Admin, User::ROLE_VIEWER => Portal::Admin,
            'client' => Portal::Client, 'business_partner' => Portal::Partner, 'influencer' => Portal::Influencer,
        ];
        foreach ($portals as $role => $portal) {
            $this->actingAsInPortal(User::factory()->create(['role' => $role, 'status' => 'active']), $portal);
            $this->get($index)->assertForbidden()->assertDontSee('restricted@example.test');
            $this->post($read)->assertForbidden();
            $this->get($review)->assertForbidden();
        }
        $this->assertDatabaseCount('onboarding_request_reads', 0);
        Notification::assertNothingSent();
    }

    public function test_missing_setup_and_source_outages_render_without_fabricated_counts(): void
    {
        $this->actingAsWithMfa(User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']));
        $index = route('admin.notifications.index');
        $read = route('admin.notifications.read');

        Schema::rename('onboarding_request_reads', 'notification_reads_setup_fixture');
        try {
            $this->notifications('setup', null, null)->assertSeeText('Notification setup is incomplete.')
                ->assertDontSee($read)->assertDontSee('SQLSTATE');
            $this->post($read)->assertRedirect($index)->assertSessionMissing('success');
        } finally {
            Schema::rename('notification_reads_setup_fixture', 'onboarding_request_reads');
        }

        Schema::rename('onboarding_requests', 'notification_source_outage_fixture');
        try {
            $this->notifications('unavailable', null, null)->assertSeeText('Notifications are temporarily unavailable.')
                ->assertDontSee($read)->assertDontSee('SQLSTATE');
            $this->post($read)->assertRedirect($index)->assertSessionHas('error')->assertSessionMissing('success');
        } finally {
            Schema::rename('notification_source_outage_fixture', 'onboarding_requests');
        }

        $this->notifications('ready', 0, 0)->assertDontSee('data-notification-group', false);
    }

    private function notifications(string $state, ?int $pending, ?int $unread): TestResponse
    {
        $response = $this->get(route('admin.notifications.index'))->assertOk()
            ->assertViewHas('notificationState', $state)
            ->assertViewHas('pendingCount', fn ($value) => $value === $pending)
            ->assertViewHas('unreadCount', fn ($value) => $value === $unread)
            ->assertSee('data-notification-centre-state="'.$state.'"', false);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));

        return $response;
    }

    private function requestFor(string $marker, array $overrides = []): OnboardingRequest
    {
        return OnboardingRequest::query()->create(array_replace([
            'workspace_id' => Workspace::defaultId(),
            'email' => $marker.'@example.test',
            'name' => 'Applicant fixture '.$marker,
            'role' => 'client',
            'purpose' => 'client',
            'status' => OnboardingStatus::PendingApproval,
            'verified_at' => now()->subHour(),
            'expires_at' => now()->addHour(),
        ], $overrides));
    }
}
