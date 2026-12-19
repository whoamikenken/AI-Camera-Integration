<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('camera:sync-personnel')->everyFiveMinutes();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::job(new \App\Jobs\DetectOverstayVisitorsJob())->everyFifteenMinutes();
Schedule::job(new \App\Jobs\ExpireNoShowVisitsJob())->dailyAt('00:00');

if (class_exists(\Illuminate\Foundation\DevCommands::class)) {
    \Illuminate\Foundation\DevCommands::artisan('serve --host=0.0.0.0 --port=8000', 'server');
    if (! env('ENABLE_VITE_DEV_SERVER', false)) {
        \Illuminate\Foundation\DevCommands::except('vite');
    }
}

