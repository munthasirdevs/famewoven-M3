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
        $trafficCard = ['traffic-today' => [2, 'admin.traffic.visitors', ['bot_filter' => 'humans', 'period' => 'today']]];
        $administratorCards = [
            'access-requests' => [1, 'admin.onboarding.index', []],
            'active-staff' => [2, 'admin.users.index', ['status' => 'active']],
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
        $this->assertCount(1, $xpath->query('//details[@data-dashboard-definitions]/summary[normalize-space(.)]'));
        $this->assertCount(count($expected), $xpath->query('//*[@data-dashboard-definition]'));
        $definitionTerms = [
            'access-requests' => ['verified', 'awaiting approval', 'default workspace', 'all saved dates'],
            'active-staff' => ['active account', 'default workspace', 'each person counts once'],
            'strategy-review' => ['pending', 'all saved dates'],
            'creator-review' => ['pending', 'all saved dates'],
            'strategy-total' => ['all saved', 'closed'],
            'creator-total' => ['all saved', 'rejected'],
            'subscriber-active' => ['subscribed', 'all saved dates'],
            'traffic-today' => ['today', strtolower(config('app.timezone')), 'each request counts separately', 'bots are excluded'],
        ];

        foreach ($actual as $card) {
            [$value, $route, $parameters] = $expected[$card['key']];
            $this->assertSame([$value, $route, $parameters], [$card['value'], $card['route'], $card['parameters']], $card['key']);
            $renderedCard = '//*[@data-dashboard-card="'.$card['key'].'"]';
            $this->assertCount(1, $xpath->query($renderedCard.'/descendant-or-self::a[@href="'.route($route, $parameters).'"]'));
            $this->assertCount(1, $xpath->query($renderedCard.'//*[@data-dashboard-value and normalize-space(.)="'.$value.'"]'));

            $definition = $xpath->query('//details[@data-dashboard-definitions]//dd[@data-dashboard-definition="'.$card['key'].'"]');
            $this->assertCount(1, $definition);
            $this->assertIsString($card['definition']);
            $this->assertNotSame('', trim($card['definition']));
            $this->assertSame(strip_tags($card['definition']), $card['definition']);
            $this->assertSame($card['definition'], trim($definition->item(0)->textContent));
            foreach ($definitionTerms[$card['key']] as $term) {
                $this->assertStringContainsString($term, strtolower($card['definition']), $card['key']);
            }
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

    public function test_active_staff_drilldown_keeps_the_snapshot_and_the_selected_dashboard_dates(): void
    {
        $beforeMidnight = now()->setTime(23, 59, 59);
        $this->travelTo($beforeMidnight);
        $reportDate = $beforeMidnight->toDateString();
        $dates = ['dashboard_date_range' => 'custom', 'dashboard_from' => $reportDate, 'dashboard_to' => $reportDate];
        $directoryFilter = ['status' => 'active', ...$dates];

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $longstandingStaff = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $longstandingStaff->created_at = $beforeMidnight->copy()->subYear();
        $longstandingStaff->save();
        $longstandingStaff->grantWorkspaceRole(User::ROLE_VIEWER);
        $staff = User::factory()->count(19)->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $suspended = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'suspended']);
        User::factory()->create(['role' => 'client', 'status' => 'active']);
        $otherWorkspace = Workspace::query()->create(['name' => 'Separate staff workspace', 'slug' => 'separate-staff-workspace']);
        $elsewhere = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $elsewhere->memberships()->create(['workspace_id' => $otherWorkspace->id, 'role' => User::ROLE_ADMIN]);
        $activeIds = [$admin->id, $longstandingStaff->id, ...$staff->modelKeys()];

        $this->actingAsWithMfa($admin);
        $dashboard = $this->get(route('admin.dashboard', ['dashboard_date_range' => 'today']))->assertOk();
        $card = collect($dashboard->viewData('cards'))->firstWhere('key', 'active-staff');
        $this->assertSame(count($activeIds), $card['value']);
        $link = $this->document($dashboard)->query('//a[@data-dashboard-card="active-staff"]/@href');
        $this->assertCount(1, $link);
        $directoryUrl = $link->item(0)->nodeValue;
        $this->assertSame(route('admin.users.index', $directoryFilter), $directoryUrl);

        $directory = $this->get($directoryUrl)->assertOk()->assertSee('Showing active staff.');
        $firstPage = $directory->viewData('users');
        $this->assertSame(count($activeIds), $firstPage->total());
        $nextPage = $firstPage->nextPageUrl();
        parse_str(parse_url($nextPage, PHP_URL_QUERY), $nextFilters);
        $this->assertEquals($directoryFilter + ['page' => '2'], $nextFilters);
        $secondPage = $this->get($nextPage)->assertOk()->viewData('users');
        $this->assertEqualsCanonicalizing($activeIds, [...$firstPage->pluck('id')->all(), ...$secondPage->pluck('id')->all()]);

        $returnLink = $this->document($directory)->query('//a[@data-dashboard-return]/@href');
        $this->assertCount(1, $returnLink);
        $returnUrl = $returnLink->item(0)->nodeValue;
        $this->assertSame(route('admin.dashboard', $dates), $returnUrl);
        $this->travelTo($beforeMidnight->copy()->addSeconds(2));
        $returned = $this->get($returnUrl)->assertOk()->viewData('dashboardDateRange');
        $this->assertSame($reportDate, $returned->start->toDateString());
        $this->assertSame($reportDate, $returned->lastDay()->toDateString());

        $unfiltered = $this->get(route('admin.users.index'))->assertOk()->viewData('users');
        $this->assertSame(count($activeIds) + 1, $unfiltered->total());
        $this->assertContains($suspended->id, $unfiltered->pluck('id')->all());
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
        $this->assertCount(0, $xpath->query('//*[@data-dashboard-definitions or @data-dashboard-definition]'));
    }

    public function test_viewer_refresh_ignores_requested_governance_and_finance_cards(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->accessRequest(['name' => 'Private governance applicant fixture']);
        $this->useBrowser()->post(route('admin.login.submit'), ['email' => $viewer->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $cookie = session()->getId();

        DB::enableQueryLog();
        $response = $this->useBrowser($cookie)->get(route('admin.dashboard', [
            'dashboardMode' => 'administrator',
            'cards' => ['access-requests', 'active-staff', 'outstanding-invoices'],
            'include_finance' => 1,
        ]));
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        DB::flushQueryLog();

        $this->assertViewerDashboard($response);
        $response->assertDontSee('Private governance applicant fixture')
            ->assertDontSee('outstanding-invoices');
        $restrictedQueries = array_filter($queries, fn (string $sql) => preg_match('/\b(?:onboarding_requests|invoices|invoice_items|invoice_payments)\b|\bselect\s+count\(\*\).*?\bfrom\s+["`]?users\b/i', $sql));
        $this->assertSame([], $restrictedQueries);
    }

    public function test_demotion_revokes_dashboard_refresh_and_saved_governance_link_before_fresh_viewer_sign_in(): void
    {
        config([
            'session.driver' => 'database',
            'session.connection' => null,
            'security.single_device_login' => false,
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->accessRequest(['name' => 'Private governance applicant fixture']);

        $refreshCookie = $this->persistAdministratorBrowser($administrator);
        $governanceCookie = $this->persistAdministratorBrowser($administrator);
        $metricsCookie = $this->persistAdministratorBrowser($administrator);
        $this->assertCount(3, array_unique([$refreshCookie, $governanceCookie, $metricsCookie]));
        $initial = $this->useBrowser($refreshCookie)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('dashboardMode', 'administrator');
        $this->assertPrivateNoStore($initial);
        $xpath = $this->document($initial);
        $refreshLink = $xpath->query('//a[@data-dashboard-refresh]/@href');
        $governanceLink = $xpath->query('//a[@data-dashboard-card="access-requests"]/@href');
        $this->assertCount(1, $refreshLink);
        $this->assertCount(1, $governanceLink);
        $refreshUrl = $refreshLink->item(0)->nodeValue;
        $governanceUrl = $governanceLink->item(0)->nodeValue;
        $this->assertSame(route('admin.dashboard'), $refreshUrl);
        $this->assertSame(route('admin.onboarding.index'), $governanceUrl);
        $this->useBrowser($governanceCookie)->get($governanceUrl)->assertOk()->assertSee('Private governance applicant fixture');

        $metricsUrl = route('admin.dashboard.metrics');
        $administratorMetrics = $this->useBrowser($metricsCookie)->getJson($metricsUrl)->assertOk()
            ->assertJsonPath('dashboardMode', 'administrator')
            ->assertJsonPath('userId', (string) $administrator->id)
            ->assertJsonPath('cards.access-requests.value', 1)
            ->assertDontSee('Private governance applicant fixture');
        $this->assertPrivateNoStore($administratorMetrics);
        $this->assertEqualsCanonicalizing(['access-requests', 'active-staff', 'strategy-review', 'creator-review', 'traffic-today'], array_keys($administratorMetrics->json('cards')));

        $directory = route('admin.users.index');
        $this->useBrowser()->actingAsWithMfa($owner)->from($directory)
            ->patch(route('admin.users.update', $administrator), ['role' => User::ROLE_VIEWER, 'status' => 'active'])
            ->assertRedirect($directory)->assertSessionDoesntHaveErrors();
        $this->assertSame(User::ROLE_VIEWER, $administrator->fresh()->staffRole());

        $this->useBrowser($refreshCookie)->get($refreshUrl)->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->useBrowser($governanceCookie)->get($governanceUrl)->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $rejectedMetrics = $this->useBrowser($metricsCookie)->getJson($metricsUrl)->assertUnauthorized()
            ->assertJsonPath('sign_in', route('admin.login'));
        $this->assertEqualsCanonicalizing(['message', 'sign_in'], array_keys($rejectedMetrics->json()));
        $this->assertPrivateNoStore($rejectedMetrics);
        $this->assertGuest();

        $this->useBrowser()->post(route('admin.login.submit'), ['email' => $administrator->email, 'password' => 'password'])
            ->assertRedirect($refreshUrl);
        $viewerCookie = session()->getId();
        $this->assertNotSame($refreshCookie, $viewerCookie);
        $this->assertNotSame($governanceCookie, $viewerCookie);
        $this->assertNotSame($metricsCookie, $viewerCookie);

        $this->assertViewerDashboard($this->useBrowser($viewerCookie)->get($refreshUrl));
        $this->useBrowser($viewerCookie)->get($governanceUrl)->assertForbidden()->assertDontSee('Private governance applicant fixture');
        $viewerMetrics = $this->useBrowser($viewerCookie)->getJson($metricsUrl)->assertOk()
            ->assertJsonPath('dashboardMode', 'viewer')
            ->assertJsonPath('userId', (string) $administrator->id)
            ->assertDontSee('Private governance applicant fixture');
        $this->assertPrivateNoStore($viewerMetrics);
        $this->assertEqualsCanonicalizing(['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'], array_keys($viewerMetrics->json('cards')));
        $this->assertNotSame($administratorMetrics->json('sessionVersion'), $viewerMetrics->json('sessionVersion'));
    }

    private function assertViewerDashboard(TestResponse $response): void
    {
        $response->assertOk()->assertViewHas('dashboardMode', 'viewer');
        $this->assertPrivateNoStore($response);
        $viewerCards = ['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'];
        $this->assertEqualsCanonicalizing($viewerCards, array_column($response->viewData('cards'), 'key'));
        $xpath = $this->document($response);
        $renderedCards = $xpath->query('//*[@data-dashboard-card]/@data-dashboard-card');
        $this->assertEqualsCanonicalizing($viewerCards, array_map(fn ($card) => $card->nodeValue, iterator_to_array($renderedCards)));
        $response->assertDontSee(route('admin.onboarding.index'))->assertDontSee(route('admin.users.index'));
    }

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    private function persistAdministratorBrowser(User $administrator): string
    {
        $this->useBrowser()->actingAsWithMfa($administrator);
        $this->app['auth']->guard('web')->login($administrator);
        session()->save();
        $cookie = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $cookie, 'user_id' => $administrator->id]);

        return $cookie;
    }

    private function useBrowser(?string $cookie = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($cookie);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }

    private function seedStaffRecords(): void
    {
        $this->travel(-1)->days();
        $workspace = Workspace::query()->create(['name' => 'Another Workspace', 'slug' => 'another-workspace']);
        $activeStaff = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $activeStaff->grantWorkspaceRole(User::ROLE_EDITOR);
        User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'suspended']);
        $external = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $external->memberships()->create(['workspace_id' => $workspace->id, 'role' => User::ROLE_ADMIN]);
        $this->accessRequest(['expires_at' => now()->addDays(2)]);
        $this->accessRequest(['workspace_id' => $workspace->id]);
        $this->accessRequest(['verified_at' => null]);
        $this->accessRequest(['status' => OnboardingStatus::Accepted]);

        foreach (['pending', 'closed'] as $status) {
            StrategyCall::query()->create([
                'name' => 'Sample Client', 'company_name' => 'Fixture Company', 'email' => 'inquiry@example.test',
                'phone' => '15550101100', 'goal' => 'Campaign', 'budget' => 'Fixed', 'details' => 'Fixture inquiry', 'status' => $status,
            ]);
        }
        foreach (['pending', 'rejected'] as $status) {
            CreatorApplication::query()->create([
                'name' => 'Sample Creator', 'email' => 'creator@example.test', 'platform' => 'YouTube',
                'handle' => 'fixture-creator', 'niche' => 'Education', 'audience_size' => '1500', 'status' => $status,
            ]);
        }
        NewsletterSubscription::query()->create(['email' => 'subscribed@example.test', 'status' => 'subscribed']);
        NewsletterSubscription::query()->create(['email' => 'unsubscribed@example.test', 'status' => 'unsubscribed']);

        $this->recordVisit('repeat-visitor', false);
        $this->travel(1)->days();
        $this->recordVisit('repeat-visitor', false);
        $this->recordVisit('repeat-visitor', false);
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
