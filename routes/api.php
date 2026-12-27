<?php

use Illuminate\Support\Facades\Route;

$registerApiV1Routes = static function (): void {
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/devices.php';
    require __DIR__.'/api/v1/telemetry.php';
    require __DIR__.'/api/v1/attendance.php';
    require __DIR__.'/api/v1/visitors.php';
    require __DIR__.'/api/v1/bots.php';
    require __DIR__.'/api/v1/payroll.php';
};

// Versioned API v1 routes (/api/v1/*) with `v1.` route name prefix to prevent duplicate names during route caching.
Route::prefix('v1')->name('v1.')->group($registerApiV1Routes);

// Backwards-compatible unversioned aliases (/api/*) preserving existing route names (e.g. `media.show`, `roles.*`).
$registerApiV1Routes();
