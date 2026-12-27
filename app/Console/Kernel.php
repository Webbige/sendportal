<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Sendportal\Base\Console\Commands\CampaignDispatchCommand;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * Core only registers CampaignDispatchCommand when runningInConsole().
     * HTTP GET /cron runs in FPM, so Artisan::call('sp:campaigns:dispatch')
     * 500s unless the command is on this kernel.
     *
     * @var array
     */
    protected $commands = [
        CampaignDispatchCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('credits:settle')->everyFiveMinutes();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
