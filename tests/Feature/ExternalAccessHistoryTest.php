<?php

namespace Tests\Feature;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExternalAccessHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_filter_only_matches_own_verified_portal_history_before_applying_the_limit(): void
    {
        $this->freezeSecond();
        $portal = Portal::Client;
        $member = User::factory()->create(['role' => $portal->roles()[0], 'status' => 'active']);
        $otherMember = User::factory()->create(['role' => $portal->roles()[0], 'status' => 'active']);
        $otherWorkspace = Workspace::query()->create(['name' => 'Other workspace', 'slug' => 'external-status-fixture']);
        $older = $this->requestRecord($member, OnboardingStatus::Denied, ['verified_at' => now()->subDays(7)]);
        for ($index = 0; $index < 6; $index++) {
            $this->requestRecord($member, OnboardingStatus::Accepted, ['verified_at' => now()->subDays($index)]);
        }
        $this->requestRecord($otherMember, OnboardingStatus::Denied);
        $this->requestRecord($member, OnboardingStatus::Denied, ['workspace_id' => $otherWorkspace->id]);
        $this->requestRecord($member, OnboardingStatus::Denied, ['purpose' => Portal::Partner->value]);
        $this->requestRecord($member, OnboardingStatus::Denied, ['role' => Portal::Partner->roles()[0]]);
        $this->requestRecord($member, OnboardingStatus::Denied, ['verified_at' => null]);
        $this->actingAsInPortal($member, $portal);

        $filtered = $this->get(route($portal->homeRoute(), ['status' => OnboardingStatus::Denied->value]))
            ->assertOk()
            ->assertViewHas('accessStatus', OnboardingStatus::Denied)
            ->assertSeeText('Clear filter')
            ->assertDontSee('Private history name fixture')
            ->assertDontSee($older->email);
        $history = $filtered->viewData('accessRequests');
        $this->assertCount(1, $history);
        $this->assertSame(OnboardingStatus::Denied, $history->sole()->status);
        $this->assertSame($older->verified_at->toIso8601String(), $history->sole()->verified_at->toIso8601String());
        $this->assertEqualsCanonicalizing(['status', 'verified_at', 'reviewed_at'], array_keys($history->sole()->getAttributes()));

        $this->get(route($portal->homeRoute(), ['status' => OnboardingStatus::Revoked->value]))
            ->assertOk()
            ->assertSeeText('No verified access requests match this status.')
            ->assertDontSeeText('No verified access requests for this workspace yet.');

        foreach ([[], ['status' => 'invalid-status-fixture'], ['status' => ['denied']]] as $query) {
            $default = $this->get(route($portal->homeRoute(), $query))->assertOk()
                ->assertViewHas('accessStatus', fn ($status) => $status === null)
                ->assertDontSee('invalid-status-fixture')
                ->assertDontSeeText('Clear filter');
            $this->assertSame(array_fill(0, 5, OnboardingStatus::Accepted), $default->viewData('accessRequests')->pluck('status')->all());
        }
    }

    private function requestRecord(User $member, OnboardingStatus $status, array $attributes = []): OnboardingRequest
    {
        return OnboardingRequest::query()->create(array_replace([
            'workspace_id' => Workspace::defaultId(),
            'user_id' => $member->id,
            'email' => Str::uuid().'@example.test',
            'name' => 'Private history name fixture',
            'purpose' => Portal::Client->value,
            'role' => Portal::Client->roles()[0],
            'status' => $status,
            'verified_at' => now(),
            'expires_at' => now()->addDay(),
        ], $attributes));
    }
}
