<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\ScheduleQuarterlyAccessReview::class,
        \App\Console\Commands\CheckExpiredTemporaryAccess::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Feature 9: Quarterly access review - scheduled monthly to check
        $schedule->command('access:review-schedule')
            ->monthly()
            ->timestamp();

        // Feature 9: Check for expired temporary access
        $schedule->command('access:check-expired')
            ->daily()
            ->timestamp();
    }
}