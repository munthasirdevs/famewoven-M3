<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\CreatorApplication;
use App\Models\StrategyCall;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardSearchTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['dashboard_date_range' => 'custom', 'dashboard_from' => '2026-03-01', 'dashboard_to' => '2026-03-31'];

    public static function staffRoles(): array
    {
        return [
            'super admin' => [User::ROLE_SUPER_ADMIN, false],
            'admin' => [User::ROLE_ADMIN, false],
            'editor' => [User::ROLE_EDITOR, true],
            'viewer' => [User::ROLE_VIEWER, false],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_search_applies_fixed_staff_status_date_and_field_scopes(string $role, bool $pendingOnly): void
    {
        $pendingCall = $this->strategy(['company_name' => 'Orchid agency']);
        $closedCall = $this->strategy(['name' => 'Orchid former contact', 'status' => 'closed']);
        $this->strategy(['name' => 'Orchid from an earlier month'], '2026-02-28 23:59:59');
        $this->strategy(['details' => 'Orchid private notes', 'email' => 'orchid@example.test']);

        $pendingCreator = $this->creator(['handle' => 'orchid-current'], '2026-03-31 23:59:59');
        $rejectedCreator = $this->creator(['handle' => 'orchid-former', 'status' => 'rejected'], '2026-03-31 23:59:59');
        $this->creator(['name' => 'Orchid from a later month'], '2026-04-01 00:00:00');
        $this->creator(['niche' => 'Orchid private details', 'email' => 'orchid-is-private@example.test']);

        $this->actingAsWithMfa(User::factory()->create(['role' => $role, 'status' => 'active']));
        $url = route('admin.dashboard.search', self::RANGE + ['dashboard_query' => 'url-term', 'scope' => 'finance']);
        $response = $this->postJson($url, [
            'dashboard_query' => 'ORCHID',
            'dashboard_date_range' => 'custom', 'dashboard_from' => '2026-02-01', 'dashboard_to' => '2026-04-30',
            'dashboardMode' => 'administrator', 'scope' => 'governance',
        ])->assertOk();

        $parameters = self::RANGE + ($pendingOnly ? ['list_status' => 'pending'] : []);
        $expectedCalls = $pendingOnly ? [$pendingCall] : [$closedCall, $pendingCall];
        $expectedCreators = $pendingOnly ? [$pendingCreator] : [$rejectedCreator, $pendingCreator];
        $response->assertExactJson(['groups' => [
            [
                'label' => 'Strategy inquiries', 'available' => true,
                'records' => array_map(fn (StrategyCall $record) => [
                    'title' => $record->company_name, 'context' => $record->name,
                    'href' => route('admin.strategy-calls.show', [$record, ...$parameters]),
                ], $expectedCalls),
            ],
            [
                'label' => 'Creator applications', 'available' => true,
                'records' => array_map(fn (CreatorApplication $record) => [
                    'title' => $record->name, 'context' => $record->handle,
                    'href' => route('admin.creators.show', [$record, ...$parameters]),
                ], $expectedCreators),
            ],
        ]]);
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->get($response->json('groups.0.records.0.href'))->assertOk();
    }

    public function test_search_uses_literal_terms_and_caps_each_source(): void
    {
        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']));
        for ($index = 1; $index <= 6; $index++) {
            $this->strategy(['company_name' => "Team_10%! {$index}"]);
            $this->creator(['name' => "Team_10%! {$index}"]);
        }
        $this->strategy(['company_name' => 'TeamX10-other! wildcard trap']);
        $this->creator(['name' => 'TeamX10-other! wildcard trap']);

        $result = $this->postJson(route('admin.dashboard.search'), ['dashboard_query' => 'Team_10%!'])->assertOk();
        $expected = ['Team_10%! 6', 'Team_10%! 5', 'Team_10%! 4', 'Team_10%! 3', 'Team_10%! 2'];
        $this->assertSame($expected, array_column($result->json('groups.0.records'), 'title'));
        $this->assertSame($expected, array_column($result->json('groups.1.records'), 'title'));
    }

    public function test_validation_ignores_terms_in_the_url_and_does_not_flash_the_body(): void
    {
        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']));

        $this->postJson(route('admin.dashboard.search', ['dashboard_query' => 'query-only fixture']), [])
            ->assertUnprocessable()->assertJsonValidationErrors('dashboard_query')->assertDontSee('query-only fixture');
        $this->post(route('admin.dashboard.search', self::RANGE), ['dashboard_query' => str_repeat('q', 101)])
            ->assertRedirect(route('admin.dashboard', self::RANGE))->assertSessionHasErrors('dashboard_query')
            ->assertSessionMissing('_old_input.dashboard_query');
        $this->post(route('admin.dashboard.search', array_replace(self::RANGE, ['dashboard_from' => 'invalid'])), [
            'dashboard_query' => 'Private form-body fixture',
        ])->assertRedirect(route('admin.dashboard'))->assertSessionHasErrors('dashboard_from')
            ->assertSessionMissing('_old_input.dashboard_query');
        $this->get(route('admin.dashboard.search'))->assertNotFound();
    }

    public function test_native_search_requires_csrf_and_does_not_grant_external_or_guest_access(): void
    {
        $endpoint = route('admin.dashboard.search');
        $this->postJson($endpoint, ['dashboard_query' => 'Orchid'])->assertUnauthorized();
        $external = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $this->actingAsInPortal($external, Portal::Client)->postJson($endpoint, ['dashboard_query' => 'Orchid'])->assertForbidden();

        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']));
        $record = $this->strategy(['company_name' => 'Orchid Agency']);
        $this->post($endpoint, ['dashboard_query' => 'ORCHID'])->assertStatus(419);
        $this->post($endpoint, ['dashboard_query' => 'ORCHID', '_token' => session()->token()])
            ->assertOk()->assertViewIs('admin.dashboard-search')->assertViewMissing('dashboard_query')
            ->assertHeader('Referrer-Policy', 'strict-origin')
            ->assertSee($record->company_name)->assertDontSee('ORCHID');
    }

    public function test_native_search_shows_the_available_source_during_a_partial_outage(): void
    {
        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']));
        $application = $this->creator(['name' => 'Orchid creator fixture']);
        Schema::rename('strategy_calls', 'strategy_calls_outage_fixture');
        try {
            $this->post(route('admin.dashboard.search'), ['dashboard_query' => 'ORCHID'])->assertOk()
                ->assertViewHas('dashboardSearchResults', fn (array $groups): bool => ! $groups[0]['available'] && $groups[1]['available'])
                ->assertSeeText('This source is temporarily unavailable. Try searching again.')
                ->assertSeeText($application->name)
                ->assertDontSee('SQLSTATE');
        } finally {
            Schema::rename('strategy_calls_outage_fixture', 'strategy_calls');
        }
    }

    public function test_invitation_quick_action_opens_the_permitted_form_without_creating_an_invitation(): void
    {
        $this->actingAsWithMfa(User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']));
        $dashboardUrl = route('admin.dashboard', self::RANGE);
        $dashboard = $this->get($dashboardUrl)->assertOk();
        $expectedInviteUrl = route('admin.users.index', ['action' => 'invite', ...self::RANGE]);
        $document = new DOMDocument;
        $options = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        $document->loadHTML($dashboard->getContent(), $options);
        $link = (new DOMXPath($document))->query('//main//a[@href="'.$expectedInviteUrl.'" and normalize-space(.)="Invite staff"]/@href');
        $this->assertCount(1, $link);

        $directory = $this->get($link->item(0)->nodeValue)->assertOk()->assertSee('data-open-staff-invitation', false);
        $document->loadHTML($directory->getContent(), $options);
        $token = (new DOMXPath($document))->query('//dialog[@id="invite-staff-dialog"]//form[@method="POST" and @action="'.route('admin.users.store').'"]//input[@name="_token" and @type="hidden"]/@value');
        $this->assertCount(1, $token);
        $this->assertSame(session()->token(), $token->item(0)->nodeValue);
        $this->assertDatabaseCount('onboarding_requests', 0);
        $this->assertDatabaseMissing('activity_logs', ['event' => 'onboarding.requested']);

        foreach ([User::ROLE_EDITOR, User::ROLE_VIEWER] as $role) {
            $this->actingAsInPortal(User::factory()->create(['role' => $role, 'status' => 'active']));
            $this->get($dashboardUrl)->assertOk()->assertDontSee('action=invite', false);
        }
    }

    private function strategy(array $attributes, string $createdAt = '2026-03-12 12:00:00'): StrategyCall
    {
        $record = new StrategyCall(array_replace([
            'name' => 'Example contact', 'company_name' => 'Example agency', 'email' => 'search@example.test',
            'phone' => '15550101412', 'goal' => 'Campaign', 'budget' => 'Fixed', 'details' => 'Inquiry', 'status' => 'pending',
        ], $attributes));
        $record->created_at = $createdAt;
        $record->save();

        return $record;
    }

    private function creator(array $attributes, string $createdAt = '2026-03-12 12:00:00'): CreatorApplication
    {
        $record = new CreatorApplication(array_replace([
            'name' => 'Example creator', 'handle' => 'example-creator', 'email' => 'search@example.test',
            'platform' => 'YouTube', 'niche' => 'Education', 'audience_size' => '1000', 'status' => 'pending',
        ], $attributes));
        $record->created_at = $createdAt;
        $record->save();

        return $record;
    }
}
