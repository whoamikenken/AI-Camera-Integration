<?php

use App\Http\Controllers\BotController;
use App\Http\Controllers\BotWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tier 1B: Verified Admin Bot Platform Webhooks (UNAUTHENTICATED, Signed)
|--------------------------------------------------------------------------
*/
Route::middleware(['throttle:bot-webhooks'])->group(function () {
    Route::post('/webhooks/bots/telegram', [BotWebhookController::class, 'handle'])
        ->defaults('platform', 'telegram');
    Route::post('/webhooks/bots/discord', [BotWebhookController::class, 'handle'])
        ->defaults('platform', 'discord');
    Route::post('/webhooks/bots/viber', [BotWebhookController::class, 'handle'])
        ->defaults('platform', 'viber');
});

/*
|--------------------------------------------------------------------------
| Tier 3: Guarded Admin Bot Management Endpoints
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

    // Verified Admin Bots (Telegram, Discord, Viber)
    Route::get('bots/integrations', [BotController::class, 'integrations'])
        ->middleware('permission:settings.view,settings.manage');
    Route::put('bots/integrations/{platform}', [BotController::class, 'updateIntegration'])
        ->middleware('permission:settings.manage');
    Route::post('bots/integrations/{platform}/register-webhook', [BotController::class, 'registerWebhook'])
        ->middleware('permission:settings.manage');
    Route::post('bots/verification-code', [BotController::class, 'issueVerificationCode']);
    Route::get('bots/subscriptions', [BotController::class, 'subscriptions']);
    Route::patch('bots/subscriptions/{id}', [BotController::class, 'updateSubscription']);
    Route::delete('bots/subscriptions/{id}', [BotController::class, 'destroySubscription']);
    Route::post('bots/subscriptions/{id}/test', [BotController::class, 'testSubscription']);
});
