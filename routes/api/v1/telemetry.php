<?php

use App\Http\Controllers\AccessLogController;
use App\Http\Controllers\DeviceAlertController;
use App\Http\Controllers\EmergencyMusterController;
use App\Http\Controllers\HttpWebhookController;
use App\Http\Controllers\StrangerSnapController;
use App\Http\Controllers\WanReversePollingController;
use App\Services\ImageStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tier 1: Hardware Webhooks (UNAUTHENTICATED)
|--------------------------------------------------------------------------
| AI Cameras push real-time events without HTTP Bearer tokens.
*/
Route::middleware(['throttle:60,1'])->group(function () {
    Route::post('/Subscribe/heartbeat', [HttpWebhookController::class, 'handleHeartbeat']);
    Route::post('/Subscribe/Verify', [HttpWebhookController::class, 'handleVerify']);
    Route::post('/Subscribe/Snap', [HttpWebhookController::class, 'handleSnap']);
    Route::post('/Subscribe/Alert', [HttpWebhookController::class, 'handleAlert']);
    Route::post('/Subscribe/PushVideo', [HttpWebhookController::class, 'handlePushVideo']);
    Route::post('/crane/heartbeat/{deviceId}', [WanReversePollingController::class, 'heartbeat']);
});

/*
|--------------------------------------------------------------------------
| Tier 3: Guarded Telemetry, Alerts & Emergency Muster Endpoints
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

    // Verification & Stranger Logs
    Route::get('access-logs', [AccessLogController::class, 'index'])->middleware('permission:attendance.view,devices.view');
    Route::get('access-logs/{accessLog}', [AccessLogController::class, 'show'])->middleware('permission:attendance.view,devices.view');

    Route::get('stranger-snaps', [StrangerSnapController::class, 'index'])->middleware('permission:devices.view');
    Route::get('stranger-snaps/{strangerSnap}', [StrangerSnapController::class, 'show'])->middleware('permission:devices.view');

    // AI Safety & Security Device Alerts
    Route::get('device-alerts', [DeviceAlertController::class, 'index'])
        ->middleware('permission:devices.view,devices.manage');
    Route::get('device-alerts/stats', [DeviceAlertController::class, 'stats'])
        ->middleware('permission:devices.view,devices.manage');
    Route::get('device-alerts/{deviceAlert}', [DeviceAlertController::class, 'show'])
        ->middleware('permission:devices.view,devices.manage');
    Route::patch('device-alerts/{deviceAlert}/status', [DeviceAlertController::class, 'updateStatus'])
        ->middleware('permission:devices.manage');
    Route::post('device-alerts/bulk-status', [DeviceAlertController::class, 'bulkUpdateStatus'])
        ->middleware('permission:devices.manage');

    // Real-Time Emergency Muster Roster & Facility Lockdown
    Route::get('emergency/muster-roster', [EmergencyMusterController::class, 'roster'])
        ->middleware('permission:devices.view,devices.manage,attendance.view,visitors.view');
    Route::get('emergency/muster-roster/export', [EmergencyMusterController::class, 'export'])
        ->middleware('permission:devices.view,devices.manage,attendance.view,visitors.view,reports.export');
    Route::post('emergency/events', [EmergencyMusterController::class, 'trigger'])
        ->middleware('permission:devices.manage,attendance.manage,visitors.manage');
    Route::put('emergency/events/{id}/resolve', [EmergencyMusterController::class, 'resolve'])
        ->middleware('permission:devices.manage,attendance.manage,visitors.manage');
    Route::patch('emergency/events/{id}/muster/{subjectId}', [EmergencyMusterController::class, 'checkin'])
        ->middleware('permission:devices.view,devices.manage,attendance.view,attendance.manage,visitors.view,visitors.manage');
});

/*
|--------------------------------------------------------------------------
| Tier 4: Secure Media Streaming (Signed URL OR Authenticated Bearer) (SEC-14)
|--------------------------------------------------------------------------
*/
Route::get('media/{path}', function (Request $request, string $path, ImageStorageService $storage) {
    $hasValidSignature = $request->hasValidSignature();
    $user = auth('sanctum')->user();

    if (!$hasValidSignature) {
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        if (!$user->hasPermission(['personnel.view', 'devices.view', 'attendance.view', 'visitors.view'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }
    }

    $media = $storage->getMedia($path);
    if (!$media) {
        abort(404, 'Media not found.');
    }

    return response($media['content'], 200, [
        'Content-Type' => $media['mime_type'],
        'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('path', '.*')->name('media.show')->middleware('throttle:media');
