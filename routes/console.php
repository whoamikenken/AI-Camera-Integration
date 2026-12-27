<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('camera:sync-personnel')->everyFiveMinutes();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();
Schedule::job(new \App\Jobs\DetectOverstayVisitorsJob())->everyFiveMinutes();
Schedule::job(new \App\Jobs\ExpireNoShowVisitsJob())->dailyAt('00:00');
Schedule::job(new \App\Jobs\ProcessScheduledOffboardingsJob())->dailyAt('00:05');
Schedule::job(new \App\Jobs\DailyAttendanceFinalizerJob())->dailyAt('23:55');
Schedule::job(new \App\Jobs\ReapExpiredDeviceCommandsJob())->everyMinute();

if (class_exists(\Illuminate\Foundation\DevCommands::class)) {
    \Illuminate\Foundation\DevCommands::artisan('serve --host=0.0.0.0 --port=8000', 'server');
    if (! filter_var($_ENV['ENABLE_VITE_DEV_SERVER'] ?? $_SERVER['ENABLE_VITE_DEV_SERVER'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        \Illuminate\Foundation\DevCommands::except('vite');
    }
}

