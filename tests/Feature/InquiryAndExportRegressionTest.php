<?php

namespace Tests\Feature;

use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\StrategyCall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InquiryAndExportRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function inquiry(): array
    {
        return [
            'name' => 'Alpha', 'company_name' => 'Sample', 'phone' => '15550123', 'email' => 'alpha@example.test',
            'goal' => 'new-launch', 'budget' => 'Not Sure Yet', 'details' => 'Product launch', 'service' => 'x-threads',
        ];
    }

    public function test_replays_keep_the_receipt_and_only_log_each_intent_once(): void
    {
        $brief = ['submission_id' => (string) Str::uuid()] + $this->inquiry();
        $receipt = $this->postJson('/contact', $brief)->assertOk()->json('ticket');
        $this->postJson('/contact', $brief)->assertOk()->assertJsonPath('ticket', $receipt);
        $this->assertDatabaseCount('strategy_calls', 1);
        $this->assertDatabaseHas('strategy_calls', ['service' => 'x-threads']);
        $this->assertDatabaseCount('activity_logs', 1);
        $brief['submission_id'] = (string) Str::uuid();
        $this->postJson('/contact', $brief)->assertOk();
        $this->assertDatabaseCount('strategy_calls', 2);

        $creator = [
            'name' => 'Alpha', 'handle' => 'alpha', 'email' => 'alpha@example.test', 'preferred_contact' => 'Email',
            'follower_count' => 30000, 'submission_id' => (string) Str::uuid(),
        ];
        $id = $this->postJson('/collaboration/creator', $creator)->assertOk()->json('application_id');
        $this->postJson('/collaboration/creator', $creator)->assertOk()->assertJsonPath('application_id', $id);
        $this->assertDatabaseCount('creator_applications', 1);
        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_services_and_inquiry_options_are_restricted_to_the_catalog(): void
    {
        config(['security.rate_limits.public_forms_per_minute' => 30]);
        $this->get('/services/index')->assertStatus(301)->assertRedirect(route('services.index'));
        $this->get('/services/unknown')->assertNotFound();
        $this->get('/contact?service=unknown')->assertOk()->assertDontSee('name="service"', false);
        $this->postJson('/contact', ['service' => 'index', 'goal' => 'bogus', 'budget' => 'bogus'] + $this->inquiry())
            ->assertUnprocessable()->assertJsonValidationErrors(['goal', 'budget', 'service']);

        $this->assertCount(14, config('service_catalog'));
        foreach (config('service_catalog') as $slug => $label) {
            $url = route('contact', ['service' => $slug]);
            $page = $this->get('/services/'.$slug)->assertOk()->getContent();
            $this->assertGreaterThanOrEqual(3, substr_count($page, $url), $slug);
            $this->get($url)->assertOk()->assertSee('name="service" value="'.$slug.'"', false);
            $this->postJson('/contact', ['service' => $slug] + $this->inquiry())->assertOk();
            $this->assertDatabaseHas('strategy_calls', ['service' => $slug]);
        }
    }

    public function test_all_three_csv_exports_follow_the_list_filters_without_pagination(): void
    {
        $this->actingAsWithMfa(User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']));
        foreach (['alpha', 'beta'] as $name) {
            $common = ['name' => $name, 'email' => $name.'@example.test'];
            StrategyCall::create($common + $this->inquiry());
            CreatorApplication::create($common + [
                'platform' => 'x', 'handle' => $name, 'niche' => 'tech', 'audience_size' => '15k-75k',
            ]);
            NewsletterSubscription::create(['email' => $common['email'], 'status' => 'subscribed']);
        }
        foreach (['strategy-calls' => ['service' => 'x-threads'], 'creators' => ['niche' => 'tech'], 'subscribers' => []] as $list => $extra) {
            $filters = ['search' => 'alpha'] + $extra;
            $this->get(route('admin.'.$list.'.index', $filters))->assertOk()
                ->assertViewHas($list === 'strategy-calls' ? 'calls' : $list, fn ($records) => $records->pluck('email')->all() === ['alpha@example.test']);
            $csv = $this->get(route('admin.'.$list.'.export', $filters + ['page' => 2]))->assertOk()->streamedContent();
            $this->assertStringContainsString('alpha@example.test', $csv);
            $this->assertStringNotContainsString('beta@example.test', $csv);
            $this->assertCount(2, explode("\n", trim($csv)));
            if ($list === 'strategy-calls') {
                $this->assertStringContainsString('x-threads', $csv);
            }
        }
    }

    public function test_legacy_presence_repair_does_not_remove_the_original_column_on_rollback(): void
    {
        $repair = require database_path('migrations/2026_12_21_000001_add_manual_availability_to_work_presence_table.php');
        $repair->up();
        $repair->down();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('work_presence', 'manual_availability'));
    }
}
