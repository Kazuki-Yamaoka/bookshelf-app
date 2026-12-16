<?php

namespace App\Console;

use App\Console\Commands\MarkExpiredReadingPlans;
use App\Console\Commands\ProcessReadingPlanReminders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // 期日を過ぎた読書計画を毎日 00:00 に期限切れへ更新
        $schedule->command(MarkExpiredReadingPlans::class)
            ->dailyAt('00:00');

        // リマインダー通知は毎日 20:00 に実行
        $schedule->command(ProcessReadingPlanReminders::class)
            ->dailyAt('20:00');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
