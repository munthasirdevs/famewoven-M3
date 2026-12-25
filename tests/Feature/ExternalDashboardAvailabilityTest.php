<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExternalDashboardAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_dashboard_keeps_workspace_access_when_request_history_is_unavailable(): void
    {
        $portal = Portal::Client;
        $member = User::factory()->create(['role' => $portal->roles()[0], 'status' => 'active']);
        $home = route($portal->homeRoute());
        $empty = 'No verified access requests for this workspace yet.';
        $unavailable = 'Access request history is temporarily unavailable.';
        $this->actingAsInPortal($member, $portal);

        $this->get($home)->assertOk()->assertSeeText($empty)->assertDontSeeText($unavailable);

        Log::spy();
        Schema::rename('onboarding_requests', 'onboarding_outage_fixture');
        try {
            $this->get($home)->assertOk()
                ->assertSeeText('Client workspace')
                ->assertSee(route($portal->routeName('security')))
                ->assertSeeText($unavailable)
                ->assertSeeText('Retry access history')
                ->assertSee($home)
                ->assertDontSeeText($empty)
                ->assertDontSee('SQLSTATE')
                ->assertDontSee('onboarding_outage_fixture');
            $this->assertAuthenticatedAs($member);
        } finally {
            Schema::rename('onboarding_outage_fixture', 'onboarding_requests');
        }

        Log::shouldHaveReceived('warning')->once()->with('Dashboard data source unavailable.', [
            'source' => 'portal-access-requests',
            'failure_type' => QueryException::class,
        ]);
        $this->get($home)->assertOk()->assertSeeText($empty)->assertDontSeeText($unavailable);
    }
}
