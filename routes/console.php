<?php

use App\Models\Workspace;
use App\Services\AuthThrottleStore;
use App\Services\OnboardingService;
use App\Services\PortalSessionRegistry;
use App\Support\WorkTaskNotices;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('workspace:invite-first-administrator {email}', function (OnboardingService $onboarding): int {
    $validated = Validator::make(['email' => $this->argument('email')], [
        'email' => ['required', 'email', 'max:255'],
    ])->validate();

    if (! $onboarding->inviteFirstAdministrator($validated['email'])) {
        $this->error('Email delivery failed. Check the mail configuration and retry.');

        return 1;
    }

    $this->info('Verification email sent. The workspace will remain locked until the invitation is accepted.');

    return 0;
})->purpose('Send a verified invitation for the first workspace administrator');

Schedule::call(fn (): int => app(AuthThrottleStore::class)->purgeExpired())
    ->name('purge-expired-authentication-throttles')
    ->hourly();

Schedule::call(fn (): int => app(PortalSessionRegistry::class)->purgeExpired(now()->timestamp))
    ->name('purge-expired-portal-sessions')
    ->hourly();

Artisan::command('work:deliver-notices', function (): int {
    $counts = WorkTaskNotices::run(Workspace::defaultId());
    $this->info(sprintf('%d delivered, %d suppressed, %d failed.', $counts['delivered'], $counts['suppressed'], $counts['failed']));

    return $counts['failed'] === 0 ? 0 : 1;
})->purpose('Queue due reminders and deliver pending in-app Work notifications');

Schedule::command('work:deliver-notices')->everyMinute();
