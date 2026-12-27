<?php

use App\Http\Controllers\AccessGroupController;
use App\Http\Controllers\AccessScheduleRuleController;
use App\Http\Controllers\BulkCampaignController;
use App\Http\Controllers\DeviceCommandController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceImportController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\SyncTaskController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

    // Device Management
    Route::get('devices', [DeviceController::class, 'index'])->middleware('permission:devices.view,devices.manage');
    Route::post('devices', [DeviceController::class, 'store'])->middleware('permission:devices.manage');
    Route::get('devices/{device}', [DeviceController::class, 'show'])->middleware('permission:devices.view,devices.manage');
    Route::put('devices/{device}', [DeviceController::class, 'update'])->middleware('permission:devices.manage');
    Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->middleware('permission:devices.delete');

    Route::post('devices/{device}/test-connection', [DeviceCommandController::class, 'testConnection'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/reboot', [DeviceCommandController::class, 'reboot'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/sys-param', [DeviceCommandController::class, 'getSysParam'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sys-param', [DeviceCommandController::class, 'setSysParam'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/mqtt-param', [DeviceCommandController::class, 'getMqttParam'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sync-mqtt', [DeviceCommandController::class, 'syncMqtt'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sync-time', [DeviceCommandController::class, 'setSysTime'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/manual-push-records', [DeviceCommandController::class, 'manualPushRecords'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/manual-push-snaps', [DeviceCommandController::class, 'manualPushSnaps'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/factory-reset', [DeviceCommandController::class, 'factoryReset'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/clear-face-database', [DeviceCommandController::class, 'deleteAllPersons'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/delete-person', [DeviceCommandController::class, 'deletePerson'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/import-personnel', [DeviceImportController::class, 'importPersonnel'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/import-personnel/{taskToken}', [DeviceImportController::class, 'importPersonnelStatus'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/stream-credentials', [DeviceCommandController::class, 'streamCredentials'])->middleware('permission:devices.view,devices.manage');
    Route::get('devices/{device}/search-camera-list', [DeviceCommandController::class, 'searchCameraList'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/subscribe', [DeviceCommandController::class, 'subscribe'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/unsubscribe', [DeviceCommandController::class, 'unsubscribe'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/subscribe', [DeviceCommandController::class, 'getSubscribe'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/device-info', [DeviceCommandController::class, 'getDeviceInformation'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/search-person', [DeviceCommandController::class, 'searchPerson'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/search-person-num', [DeviceCommandController::class, 'searchPersonNum'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/handshake-data', [DeviceCommandController::class, 'getHandSharkData'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/handshake-data', [DeviceCommandController::class, 'setHandSharkData'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/flow-count', [DeviceCommandController::class, 'getCount'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/upgrade', [DeviceCommandController::class, 'upgradeFirmware'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/audit', [DeviceImportController::class, 'audit'])->middleware('permission:devices.view,devices.audit,devices.manage');

    // Fleet Bulk Operations (Milestone M4)
    Route::post('devices/bulk-reboot', [DeviceCommandController::class, 'bulkReboot'])->middleware('permission:devices.manage');
    Route::post('devices/bulk-sync-mqtt', [DeviceCommandController::class, 'bulkSyncMqtt'])->middleware('permission:devices.manage');

    // Device Downlink Command Tickets (Milestone M5)
    Route::get('device-commands/{command}', [DeviceCommandController::class, 'commandStatus'])->middleware('permission:devices.view,devices.manage');

    // Personnel / Face Library
    Route::get('personnel', [PersonnelController::class, 'index'])->middleware('permission:personnel.view');
    Route::post('personnel', [PersonnelController::class, 'store'])->middleware('permission:personnel.create');

    // Personnel Bulk Operations (Milestone M4)
    Route::post('personnel/bulk-sync', [PersonnelController::class, 'bulkSync'])->middleware('permission:personnel.sync,devices.manage');
    Route::post('personnel/bulk-delete', [PersonnelController::class, 'bulkDelete'])->middleware('permission:personnel.delete');

    Route::get('personnel/{personnel}', [PersonnelController::class, 'show'])->middleware('permission:personnel.view');
    Route::put('personnel/{personnel}', [PersonnelController::class, 'update'])->middleware('permission:personnel.edit');
    Route::post('personnel/{personnel}', [PersonnelController::class, 'update'])->middleware('permission:personnel.edit');
    Route::delete('personnel/{personnel}', [PersonnelController::class, 'destroy'])->middleware('permission:personnel.delete');
    Route::post('personnel/{personnel}/sync-now', [PersonnelController::class, 'syncNow'])->middleware('permission:personnel.sync');
    Route::post('personnel/{personnel}/convert-to-employee', [PersonnelController::class, 'convertToEmployee'])->middleware('permission:personnel.edit,employees.create');
    Route::post('personnel/{personnel}/erase-biometrics', [PersonnelController::class, 'eraseBiometrics'])->middleware('permission:personnel.delete,settings.manage');

    // Bulk Campaign Progress & Inspection (Milestone M4)
    Route::get('bulk-campaigns', [BulkCampaignController::class, 'index'])->middleware('permission:devices.view,personnel.view,devices.manage');
    Route::get('bulk-campaigns/{id}', [BulkCampaignController::class, 'show'])->middleware('permission:devices.view,personnel.view,devices.manage');

    // Access Control Groups & Security Zones (Milestone M2)
    Route::get('access-groups', [AccessGroupController::class, 'index'])->middleware('permission:devices.view,devices.manage,personnel.view');
    Route::post('access-groups', [AccessGroupController::class, 'store'])->middleware('permission:devices.manage');
    Route::get('access-groups/{id}', [AccessGroupController::class, 'show'])->middleware('permission:devices.view,devices.manage,personnel.view');
    Route::put('access-groups/{id}', [AccessGroupController::class, 'update'])->middleware('permission:devices.manage');
    Route::delete('access-groups/{id}', [AccessGroupController::class, 'destroy'])->middleware('permission:devices.manage');
    Route::post('access-groups/{id}/sync-now', [AccessGroupController::class, 'syncNow'])->middleware('permission:devices.manage,personnel.sync');

    // Time-Windowed Access Schedule Rules
    Route::apiResource('access-schedule-rules', AccessScheduleRuleController::class)
        ->middleware('permission:devices.view,devices.manage');

    // Sync Tasks Outbox
    Route::get('sync-tasks', [SyncTaskController::class, 'index'])->middleware('permission:devices.manage');
    Route::post('sync-tasks/retry-failed', [SyncTaskController::class, 'retryFailed'])->middleware('permission:personnel.sync,devices.manage');
    Route::post('sync-tasks/{syncTask}/retry', [SyncTaskController::class, 'retry'])->middleware('permission:personnel.sync,devices.manage');
});
