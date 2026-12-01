<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordRecoveryLink;
use App\Models\User;
use App\Services\PasswordRecoveryThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PasswordRecoveryThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_quota_is_shared_across_sources_and_respects_rolling_boundaries(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $throttle = app(PasswordRecoveryThrottle::class);
        $this->assertTrue($throttle->allows('recipient@example.test', '192.0.2.1'));

        $this->travelTo($start->copy()->addSeconds(59));
        $this->assertFalse($throttle->allows(' Recipient@Example.Test ', '192.0.2.2'));

        $this->travelTo($start->copy()->addSeconds(60));
        $this->assertTrue($throttle->allows('recipient@example.test', '192.0.2.2'));

        $this->travelTo($start->copy()->addSeconds(120));
        $this->assertTrue($throttle->allows('recipient@example.test', '192.0.2.3'));

        $this->travelTo($start->copy()->addSeconds(899));
        $this->assertFalse($throttle->allows('recipient@example.test', '192.0.2.4'));

        $this->travelTo($start->copy()->addSeconds(900));
        $this->assertTrue($throttle->allows('recipient@example.test', '192.0.2.4'));
    }

    public function test_source_quota_counts_distinct_identifiers_and_reopens_after_one_hour(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $throttle = app(PasswordRecoveryThrottle::class);

        for ($index = 0; $index < 10; $index++) {
            $this->assertTrue($throttle->allows("recipient{$index}@example.test", '2001:db8::cafe'));
        }

        $this->travelTo($start->copy()->addSeconds(3599));
        $this->assertFalse($throttle->allows('next@example.test', '2001:0DB8:0:0:0:0:0:CAFE'));
        $this->assertTrue($throttle->allows('next@example.test', '2001:db8::beef'));

        $this->travelTo($start->copy()->addSeconds(3600));
        $this->assertTrue($throttle->allows('later@example.test', '2001:db8::cafe'));
    }

    public function test_public_response_is_the_same_when_source_quota_suppresses_delivery(): void
    {
        Queue::fake();
        $account = User::factory()->create(['email' => 'recipient@example.test', 'status' => 'active']);
        $start = now()->startOfSecond();
        $this->travelTo($start);

        for ($index = 0; $index < 10; $index++) {
            $this->post('/forgot-password', ['email' => "unknown{$index}@example.test"])
                ->assertRedirect('/forgot-password');
        }

        $message = session('success');
        $this->post('/forgot-password', ['email' => $account->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', $message);
        Queue::assertPushed(SendPasswordRecoveryLink::class, 10);

        $this->travelTo($start->copy()->addHour());
        $this->post('/forgot-password', ['email' => $account->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', $message);
        Queue::assertPushed(SendPasswordRecoveryLink::class, 11);
    }
}
