<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/login', function () {
    return redirect('/');
})->name('login');

// Mock Camera Hardware API Endpoint for local testing & development
if (app()->environment('local', 'testing')) {
    Route::post('/action/{operator}', function (string $operator, Request $request) {
        $input = $request->all();
        $info = $input['info'] ?? [];
        $deviceId = $info['DeviceID'] ?? 'DEV-MOCK-001';

        return response()->json([
            'operator' => $operator,
            'code' => 200,
            'info' => [
                'Result' => 'Ok',
                'DeviceID' => $deviceId,
                'Name' => 'Simulated Edge AI Camera',
                'Version' => 'v4.2.1-mock',
                'DeviceType' => 0,
                'MQEnable' => 1,
                'MQAddr' => '127.0.0.1',
                'MQPort' => 1883,
                'MQTopic' => "mqtt/face/{$deviceId}",
                'Detail' => 'Mock hardware camera endpoint responded successfully',
            ],
        ]);
    });
}

// Camera HTTP Webhook Event Push Endpoints (HTTP Protocol V1.13 Section 3)
Route::middleware(['throttle:60,1'])->group(function () {
    Route::post('/Subscribe/heartbeat', [\App\Http\Controllers\HttpWebhookController::class, 'handleHeartbeat']);
    Route::post('/Subscribe/Verify', [\App\Http\Controllers\HttpWebhookController::class, 'handleVerify']);
    Route::post('/Subscribe/Snap', [\App\Http\Controllers\HttpWebhookController::class, 'handleSnap']);
    Route::post('/Subscribe/Alert', [\App\Http\Controllers\HttpWebhookController::class, 'handleAlert']);
    Route::post('/Subscribe/PushVideo', [\App\Http\Controllers\HttpWebhookController::class, 'handlePushVideo']);
});

// WAN HTTP Reverse Polling v1.01 Heartbeat Endpoint
Route::post('/crane/heartbeat/{deviceId}', [\App\Http\Controllers\WanReversePollingController::class, 'heartbeat'])
    ->middleware('throttle:120,1');
