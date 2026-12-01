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
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleDashboardTest extends TestCase
{
    use RefreshDatabase;

    public static function staffDashboards(): array
    {
        $reviewCards = [
            'strategy-review' => [1, 'admin.strategy-calls.index', ['status' => 'pending']],
            'creator-review' => [1, 'admin.creators.index', ['status' => 'pending']],
        ];
        $trafficCard = ['traffic-today' => [1, 'admin.traffic.index', ['period' => 'today']]];
        $administratorCards = [
            'access-requests' => [1, 'admin.onboarding.index', []],
            'active-staff' => [2, 'admin.users.index', []],
            ...$reviewCards,
            ...$trafficCard,
        ];

        return [
            'super admin' => [User::ROLE_SUPER_ADMIN, 'administrator', $administratorCards],
            'admin' => [User::ROLE_ADMIN, 'administrator', $administratorCards],
            'editor' => [User::ROLE_EDITOR, 'editor', $reviewCards],
            'viewer' => [User::ROLE_VIEWER, 'viewer', [
                'strategy-total' => [2, 'admin.strategy-calls.index', []],
                'creator-total' => [2, 'admin.creators.index', []],
                'subscriber-active' => [1, 'admin.subscribers.index', ['status' => 'subscribed']],
                ...$trafficCard,
            ]],
        ];
    }

    #[DataProvider('staffDashboards')]
    public function test_staff_dashboard_uses_permitted_cards_and_current_record_counts(string $role, string $mode, array $expected): void
    {
        $this->freezeSecond();
        $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
        $this->seedStaffRecords();
        $this->actingAsWithMfa($staff);

        DB::enableQueryLog();
        $response = $this->get(route('admin.dashboard'));
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        DB::flushQueryLog();

        $response->assertOk()->assertViewHas('dashboardMode', $mode)
            ->assertViewMissing('systemInfo')->assertViewMissing('recentActivities')
            ->assertDontSee('Internal audit description fixture')
            ->assertDontSee('192.0.2.156')
            ->assertDontSee('Host Environment')
            ->assertDontSee('sqlite (:memory:)');
        $readsAccessRequests = collect($queries)->contains(fn (string $sql) => str_contains($sql, 'onboarding_requests'));
        $this->assertSame($mode === 'administrator', $readsAccessRequests);

        $xpath = $this->document($response);
        $this->assertCount(1, $xpath->query('//*[@data-dashboard-mode="'.$mode.'"]'));
        $this->assertCount(count($expected), $xpath->query('//*[@data-dashboard-card]'));
        $actual = $response->viewData('cards');
        $this->assertEqualsCanonicalizing(array_keys($expected), array_column($actual, 'key'));

        foreach ($actual as $card) {
            [$value, $route, $parameters] = $expected[$card['key']];
            $this->assertSame([$value, $route, $parameters], [$card['value'], $card['route'], $card['parameters']], $card['key']);
            $renderedCard = '//*[@data-dashboard-card="'.$card['key'].'"]';
            $this->assertCount(1, $xpath->query($renderedCard.'/descendant-or-self::a[@href="'.route($route, $parameters).'"]'));
            $this->assertCount(1, $xpath->query($renderedCard.'//*[@data-dashboard-value and normalize-space(.)="'.$value.'"]'));
        }

        if ($mode !== 'administrator') {
            $response->assertDontSee(route('admin.logs.system'));
        }
    }

    public static function externalDashboards(): array
    {
        return [
            'influencer' => [Portal::Influencer, 'influencer'],
            'partner' => [Portal::Partner, 'business_partner'],
            'client' => [Portal::Client, 'client'],
        ];
    }

    #[DataProvider('externalDashboards')]
    public function test_external_dashboard_shows_only_verified_requests_linked_to_the_signed_in_portal(Portal $portal, string $role): void
    {
        $this->freezeSecond();
        $member = User::factory()->create(['email' => 'member-dashboard@example.test', 'role' => $role, 'status' => 'active']);
        $other = User::factory()->create(['role' => $role, 'status' => 'active']);
        $workspace = Workspace::query()->create(['name' => 'Another Workspace', 'slug' => 'another-workspace']);
        $own = [
            'user_id' => $member->id,
            'purpose' => $portal->value,
            'role' => $role,
            'status' => OnboardingStatus::Accepted,
        ];
        $verifiedAt = now()->subDays(2)->setTime(11, 8);
        $this->accessRequest(array_replace($own, [
            'name' => 'Private onboarding name fixture',
            'email' => 'previous-member-address@example.test',
            'verified_at' => $verifiedAt,
            'reviewed_at' => now()->subDay(),
        ]));
        $this->accessRequest(array_replace($own, ['user_id' => $other->id]));
        $this->accessRequest(array_replace($own, ['workspace_id' => $workspace->id]));
        $this->accessRequest(array_replace($own, ['purpose' => $portal === Portal::Client ? 'partner' : 'client']));
        $this->accessRequest(array_replace($own, ['role' => $role === 'client' ? 'business_partner' : 'client']));
        $this->accessRequest(array_replace($own, ['verified_at' => null]));
        $this->accessRequest(array_replace($own, ['email' => $member->email, 'user_id' => null]));

        $this->post(route($portal->routeName('login.submit')), ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(route($portal->homeRoute()));

        $response = $this->get(route($portal->homeRoute()))->assertOk()
            ->assertDontSee('Private onboarding name fixture')
            ->assertDontSee('previous-member-address@example.test')
            ->assertDontSee(route('admin.onboarding.index'));
        $requests = $response->viewData('accessRequests');
        $this->assertCount(1, $requests);
        $this->assertEqualsCanonicalizing(['status', 'verified_at', 'reviewed_at'], array_keys($requests->first()->getAttributes()));
        $this->assertSame(OnboardingStatus::Accepted, $requests->first()->status);
        $this->assertSame($verifiedAt->toIso8601String(), $requests->first()->verified_at->toIso8601String());

        $xpath = $this->document($response);
        $this->assertCount(1, $xpath->query('//*[@data-access-requests]//*[@data-access-request]'));
        $this->assertCount(1, $xpath->query('//*[@data-access-requests]//*[@data-access-request]//time[@datetime="'.$verifiedAt->toIso8601String().'"]'));
        $this->assertCount(0, $xpath->query('//*[@data-dashboard-card]'));
    }

    private function seedStaffRecords(): void
    {
        $workspace = Workspace::query()->create(['name' => 'Another Workspace', 'slug' => 'another-workspace']);
        User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'suspended']);
        $external = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $external->memberships()->create(['workspace_id' => $workspace->id, 'role' => User::ROLE_ADMIN]);
        $this->accessRequest();
        $this->accessRequest(['workspace_id' => $workspace->id]);
        $this->accessRequest(['verified_at' => null]);
        $this->accessRequest(['status' => OnboardingStatus::Accepted]);

        foreach (['pending', 'contacted'] as $status) {
            StrategyCall::query()->create([
                'name' => 'Sample Client', 'company_name' => 'Fixture Company', 'email' => 'inquiry@example.test',
                'phone' => '15550101100', 'goal' => 'Campaign', 'budget' => 'Fixed', 'details' => 'Fixture inquiry', 'status' => $status,
            ]);
        }
        foreach (['pending', 'accepted'] as $status) {
            CreatorApplication::query()->create([
                'name' => 'Sample Creator', 'email' => 'creator@example.test', 'platform' => 'YouTube',
                'handle' => 'fixture-creator', 'niche' => 'Education', 'audience_size' => '1500', 'status' => $status,
            ]);
        }
        NewsletterSubscription::query()->create(['email' => 'subscribed@example.test', 'status' => 'subscribed']);
        NewsletterSubscription::query()->create(['email' => 'unsubscribed@example.test', 'status' => 'unsubscribed']);

        $this->travel(-1)->days();
        $this->recordVisit('yesterday', false);
        $this->travel(1)->days();
        $this->recordVisit('today', false);
        $this->recordVisit('bot', true);
        ActivityLog::query()->create([
            'event' => 'fixture.internal_audit', 'description' => 'Internal audit description fixture',
            'ip_address' => '192.0.2.156', 'created_at' => now(),
        ]);
    }

    private function recordVisit(string $identifier, bool $bot): void
    {
        VisitorTraffic::query()->create([
            'visitor_id' => 'dashboard-fixture-'.$identifier, 'path' => '/', 'url' => 'https://dashboard-fixture.example.test/',
            'status_code' => 200, 'is_bot' => $bot,
        ]);
    }

    private function accessRequest(array $attributes = []): void
    {
        OnboardingRequest::query()->create(array_replace([
            'workspace_id' => Workspace::defaultId(),
            'email' => fake()->unique()->safeEmail(),
            'purpose' => 'client',
            'role' => 'client',
            'status' => OnboardingStatus::PendingApproval,
            'verified_at' => now()->subHour(),
            'expires_at' => now()->addHour(),
        ], $attributes));
    }

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
