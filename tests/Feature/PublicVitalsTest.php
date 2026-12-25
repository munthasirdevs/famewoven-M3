<?php

namespace Tests\Feature;

use App\Support\AnalyticsConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class PublicVitalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_vitals_only_log_validated_metrics_for_consented_public_visits(): void
    {
        config(['performance.rum_sample_rate' => 1]);
        $url = '/telemetry/web-vitals';
        $payload = ['page' => '/about', 'metric' => 'LCP', 'value' => 920, 'network' => '4g'];
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('info')->once()->with('web-vital', $payload);
        Log::shouldReceive('channel')->once()->with('performance')->andReturn($logger);

        $this->postJson($url, $payload)->assertNoContent();
        $this->withCredentials()->withCookie(AnalyticsConsent::COOKIE_NAME, '1:analytics:'.now()->timestamp);
        $this->postJson($url, $payload, ['Sec-GPC' => '1'])->assertNoContent();
        $this->postJson($url, array_replace($payload, ['page' => '/admin/dashboard']))->assertUnprocessable();
        $this->postJson($url, array_replace($payload, ['value' => -1]))->assertUnprocessable();
        $this->postJson($url, $payload + ['identifier' => 'ignored'])->assertNoContent();

        config(['performance.rum_sample_rate' => 0]);
        $this->postJson($url, $payload)->assertNotFound();
    }
}
