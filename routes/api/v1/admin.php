<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardStatsController;
use App\Http\Controllers\NotificationChannelController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tier 2: Public Authentication & Public Settings (UNAUTHENTICATED)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
});

Route::get('settings/public', [SettingController::class, 'publicSettings'])->middleware('throttle:60,1');

/*
|--------------------------------------------------------------------------
| Tier 3: Guarded Admin, Auth Profile, RBAC, Org & Notification Endpoints
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

    // Current user session & profile
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'profile']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::get('/user', [AuthController::class, 'profile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::put('/password', [AuthController::class, 'changePassword']);
        Route::get('/permissions', [AuthController::class, 'permissions']);
    });

    // Dashboard Metrics
    Route::get('/stats', [DashboardStatsController::class, 'index'])->middleware('permission:devices.view,attendance.view');

    // RBAC Administration & User Management
    Route::apiResource('roles', RoleController::class)->middleware('permission:roles.manage');
    Route::get('permissions', [RoleController::class, 'permissions'])->middleware('permission:roles.manage');

    Route::get('users', [UserController::class, 'index'])->middleware('permission:users.view,users.manage');
    Route::post('users', [UserController::class, 'store'])->middleware('permission:users.manage');
    Route::get('users/{user}', [UserController::class, 'show'])->middleware('permission:users.view,users.manage');
    Route::put('users/{user}', [UserController::class, 'update'])->middleware('permission:users.manage');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.manage');

    // Organization Hierarchy
    Route::get('organizations', [OrganizationController::class, 'index'])->middleware('permission:organizations.view,organizations.manage');
    Route::get('organizations/{organization}', [OrganizationController::class, 'show'])->middleware('permission:organizations.view,organizations.manage');
    Route::post('organizations', [OrganizationController::class, 'store'])->middleware('permission:organizations.manage');
    Route::put('organizations/{organization}', [OrganizationController::class, 'update'])->middleware('permission:organizations.manage');
    Route::delete('organizations/{organization}', [OrganizationController::class, 'destroy'])->middleware('permission:organizations.manage');

    // Locations
    Route::get('locations', [OrganizationController::class, 'listLocations'])->middleware('permission:organizations.view,organizations.manage');
    Route::post('locations', [OrganizationController::class, 'storeLocation'])->middleware('permission:organizations.manage');
    Route::get('locations/{location}', [OrganizationController::class, 'showLocation'])->middleware('permission:organizations.view,organizations.manage');
    Route::put('locations/{location}', [OrganizationController::class, 'updateLocation'])->middleware('permission:organizations.manage');
    Route::delete('locations/{location}', [OrganizationController::class, 'destroyLocation'])->middleware('permission:organizations.manage');

    // Departments
    Route::get('departments/tree', [OrganizationController::class, 'departmentTree'])->middleware('permission:organizations.view,organizations.manage');
    Route::get('departments', [OrganizationController::class, 'listDepartments'])->middleware('permission:organizations.view,organizations.manage');
    Route::post('departments', [OrganizationController::class, 'storeDepartment'])->middleware('permission:organizations.manage');
    Route::get('departments/{department}', [OrganizationController::class, 'showDepartment'])->middleware('permission:organizations.view,organizations.manage');
    Route::put('departments/{department}', [OrganizationController::class, 'updateDepartment'])->middleware('permission:organizations.manage');
    Route::delete('departments/{department}', [OrganizationController::class, 'destroyDepartment'])->middleware('permission:organizations.manage');

    // Designations
    Route::get('designations', [OrganizationController::class, 'listDesignations'])->middleware('permission:organizations.view,organizations.manage');
    Route::post('designations', [OrganizationController::class, 'storeDesignation'])->middleware('permission:organizations.manage');
    Route::get('designations/{designation}', [OrganizationController::class, 'showDesignation'])->middleware('permission:organizations.view,organizations.manage');
    Route::put('designations/{designation}', [OrganizationController::class, 'updateDesignation'])->middleware('permission:organizations.manage');
    Route::delete('designations/{designation}', [OrganizationController::class, 'destroyDesignation'])->middleware('permission:organizations.manage');

    // Global Settings
    Route::get('settings', [SettingController::class, 'index'])->middleware('permission:settings.view,settings.manage');
    Route::put('settings', [SettingController::class, 'update'])->middleware('permission:settings.manage');
    Route::put('settings/bulk', [SettingController::class, 'update'])->middleware('permission:settings.manage');
    Route::post('settings/bulk', [SettingController::class, 'update'])->middleware('permission:settings.manage');
    Route::post('settings/reset', [SettingController::class, 'reset'])->middleware('permission:settings.manage');

    // Audit Trail
    Route::get('audit-logs', [SettingController::class, 'auditLogs'])->middleware('permission:settings.view,settings.manage');
    Route::get('audit-logs/{auditLog}', [SettingController::class, 'showAuditLog'])->middleware('permission:settings.view,settings.manage');

    // In-App Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->middleware('permission:selfservice.view,attendance.view');
    Route::put('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->middleware('permission:selfservice.view,attendance.view');
    Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->middleware('permission:selfservice.view,attendance.view');

    // External Notification Channels (Discord, Telegram, Slack, Teams, Webhook)
    Route::get('notification-channels', [NotificationChannelController::class, 'index'])
        ->middleware('permission:settings.view,settings.manage');
    Route::post('notification-channels', [NotificationChannelController::class, 'store'])
        ->middleware('permission:settings.manage');
    Route::put('notification-channels/{id}', [NotificationChannelController::class, 'update'])
        ->middleware('permission:settings.manage');
    Route::delete('notification-channels/{id}', [NotificationChannelController::class, 'destroy'])
        ->middleware('permission:settings.manage');
    Route::post('notification-channels/{id}/test', [NotificationChannelController::class, 'test'])
        ->middleware('permission:settings.manage');
    Route::get('notification-channels/{id}/deliveries', [NotificationChannelController::class, 'deliveries'])
        ->middleware('permission:settings.view,settings.manage');
    Route::post('notification-channels/{id}/deliveries/{deliveryId}/replay', [NotificationChannelController::class, 'replayDelivery'])
        ->middleware('permission:settings.manage');
    Route::post('notification-channels/{id}/rotate-secret', [NotificationChannelController::class, 'rotateSecret'])
        ->middleware('permission:settings.manage');
});
