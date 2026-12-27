<?php

use App\Http\Controllers\VisitorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

    // Visitor Management System
    Route::get('visitors/search', [VisitorController::class, 'search'])->middleware('permission:visitors.view,visitors.checkin,visitors.manage');
    Route::get('visitors', [VisitorController::class, 'index'])->middleware('permission:visitors.view');
    Route::post('visitors', [VisitorController::class, 'store'])->middleware('permission:visitors.manage,visitors.checkin');
    Route::get('visitors/{id}/history', [VisitorController::class, 'history'])->middleware('permission:visitors.view');
    Route::get('visitors/{id}', [VisitorController::class, 'show'])->middleware('permission:visitors.view');
    Route::put('visitors/{id}', [VisitorController::class, 'update'])->middleware('permission:visitors.manage');
    Route::post('visitors/{id}/block', [VisitorController::class, 'block'])->middleware('permission:visitors.manage');
    Route::post('visitors/{id}/erase-biometrics', [VisitorController::class, 'eraseBiometrics'])->middleware('permission:visitors.manage,settings.manage');

    Route::get('visits/stats', [VisitorController::class, 'stats'])->middleware('permission:visitors.view');
    Route::get('visits/overstayed', [VisitorController::class, 'overstayed'])->middleware('permission:visitors.view');
    Route::get('visits', [VisitorController::class, 'listVisits'])->middleware('permission:visitors.view');
    Route::post('visits', [VisitorController::class, 'preRegister'])->middleware('permission:visitors.preregister,visitors.checkin,visitors.manage');
    Route::post('visits/pre-register', [VisitorController::class, 'preRegister'])->middleware('permission:visitors.preregister,visitors.checkin,visitors.manage');
    Route::post('visits/express-check-in', [VisitorController::class, 'expressCheckIn'])->middleware('permission:visitors.checkin,visitors.manage');
    Route::get('visits/{id}', [VisitorController::class, 'showVisit'])->middleware('permission:visitors.view');
    Route::put('visits/{id}/check-in', [VisitorController::class, 'checkIn'])->middleware('permission:visitors.checkin,visitors.manage');
    Route::put('visits/{id}/check-out', [VisitorController::class, 'checkOut'])->middleware('permission:visitors.checkout,visitors.manage');
    Route::post('visits/{id}/retry-sync', [VisitorController::class, 'retrySync'])->middleware('permission:visitors.checkin,visitors.manage');
    Route::match(['post', 'put'], 'visits/{id}/cancel', [VisitorController::class, 'cancel'])->middleware('permission:visitors.preregister,visitors.checkin,visitors.manage');
});
