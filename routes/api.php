<?php

use App\Http\Controllers\AccessGroupController;
use App\Http\Controllers\AccessLogController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BotController;
use App\Http\Controllers\BotWebhookController;
use App\Http\Controllers\BulkCampaignController;
use App\Http\Controllers\CompensationProfileController;
use App\Http\Controllers\DashboardStatsController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HttpWebhookController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OvertimeRequestController;
use App\Http\Controllers\PayComponentController;
use App\Http\Controllers\PayrollAdjustmentController;
use App\Http\Controllers\PayrollExportController;
use App\Http\Controllers\PayrollPolicyController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\RegularizationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StrangerSnapController;
use App\Http\Controllers\SyncTaskController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\WanReversePollingController;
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
| Tier 2: Public Endpoints (UNAUTHENTICATED)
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
| Tier 3: Guarded Domain Endpoints (AUTHENTICATED via auth:sanctum & active)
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

    // Device Management
    Route::get('devices', [DeviceController::class, 'index'])->middleware('permission:devices.view,devices.manage');
    Route::post('devices', [DeviceController::class, 'store'])->middleware('permission:devices.manage');
    Route::get('devices/{device}', [DeviceController::class, 'show'])->middleware('permission:devices.view,devices.manage');
    Route::put('devices/{device}', [DeviceController::class, 'update'])->middleware('permission:devices.manage');
    Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->middleware('permission:devices.delete');

    Route::post('devices/{device}/test-connection', [DeviceController::class, 'testConnection'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/reboot', [DeviceController::class, 'reboot'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/sys-param', [DeviceController::class, 'getSysParam'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sys-param', [DeviceController::class, 'setSysParam'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/mqtt-param', [DeviceController::class, 'getMqttParam'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sync-mqtt', [DeviceController::class, 'syncMqtt'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/sync-time', [DeviceController::class, 'setSysTime'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/manual-push-records', [DeviceController::class, 'manualPushRecords'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/manual-push-snaps', [DeviceController::class, 'manualPushSnaps'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/factory-reset', [DeviceController::class, 'factoryReset'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/clear-face-database', [DeviceController::class, 'deleteAllPersons'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/delete-person', [DeviceController::class, 'deletePerson'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/import-personnel', [DeviceController::class, 'importPersonnel'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/import-personnel/{taskToken}', [DeviceController::class, 'importPersonnelStatus'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/stream-credentials', [DeviceController::class, 'streamCredentials'])->middleware('permission:devices.view,devices.manage');
    Route::get('devices/{device}/search-camera-list', [DeviceController::class, 'searchCameraList'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/subscribe', [DeviceController::class, 'subscribe'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/unsubscribe', [DeviceController::class, 'unsubscribe'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/subscribe', [DeviceController::class, 'getSubscribe'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/device-info', [DeviceController::class, 'getDeviceInformation'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/search-person', [DeviceController::class, 'searchPerson'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/search-person-num', [DeviceController::class, 'searchPersonNum'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/handshake-data', [DeviceController::class, 'getHandSharkData'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/handshake-data', [DeviceController::class, 'setHandSharkData'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/flow-count', [DeviceController::class, 'getCount'])->middleware('permission:devices.manage');
    Route::post('devices/{device}/upgrade', [DeviceController::class, 'upgradeFirmware'])->middleware('permission:devices.manage');
    Route::get('devices/{device}/audit', [DeviceController::class, 'audit'])->middleware('permission:devices.view,devices.audit,devices.manage');

    // Fleet Bulk Operations (Milestone M4)
    Route::post('devices/bulk-reboot', [DeviceController::class, 'bulkReboot'])->middleware('permission:devices.manage');
    Route::post('devices/bulk-sync-mqtt', [DeviceController::class, 'bulkSyncMqtt'])->middleware('permission:devices.manage');

    // Device Downlink Command Tickets (Milestone M5)
    Route::get('device-commands/{command}', [DeviceController::class, 'commandStatus'])->middleware('permission:devices.view,devices.manage');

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

    // Verification & Stranger Logs
    Route::get('access-logs', [AccessLogController::class, 'index'])->middleware('permission:attendance.view,devices.view');
    Route::get('access-logs/{accessLog}', [AccessLogController::class, 'show'])->middleware('permission:attendance.view,devices.view');

    Route::get('stranger-snaps', [StrangerSnapController::class, 'index'])->middleware('permission:devices.view');
    Route::get('stranger-snaps/{strangerSnap}', [StrangerSnapController::class, 'show'])->middleware('permission:devices.view');

    // AI Safety & Security Device Alerts
    Route::get('device-alerts', [\App\Http\Controllers\DeviceAlertController::class, 'index'])
        ->middleware('permission:devices.view,devices.manage');
    Route::get('device-alerts/stats', [\App\Http\Controllers\DeviceAlertController::class, 'stats'])
        ->middleware('permission:devices.view,devices.manage');
    Route::get('device-alerts/{deviceAlert}', [\App\Http\Controllers\DeviceAlertController::class, 'show'])
        ->middleware('permission:devices.view,devices.manage');
    Route::patch('device-alerts/{deviceAlert}/status', [\App\Http\Controllers\DeviceAlertController::class, 'updateStatus'])
        ->middleware('permission:devices.manage');
    Route::post('device-alerts/bulk-status', [\App\Http\Controllers\DeviceAlertController::class, 'bulkUpdateStatus'])
        ->middleware('permission:devices.manage');

    // Employees & Directory
    Route::get('employees', [EmployeeController::class, 'index'])
        ->middleware('permission:employees.view,employees.manage');
    Route::post('employees', [EmployeeController::class, 'store'])
        ->middleware('permission:employees.create,employees.manage');
    Route::get('employees/export', [EmployeeController::class, 'export'])
        ->middleware('permission:employees.export,employees.view,employees.manage');
    Route::post('employees/import', [EmployeeController::class, 'import'])
        ->middleware('permission:employees.import,employees.create,employees.manage');
    Route::get('employees/{id}', [EmployeeController::class, 'show'])
        ->middleware('permission:employees.view,employees.manage');
    Route::put('employees/{id}', [EmployeeController::class, 'update'])
        ->middleware('permission:employees.edit,employees.manage');
    Route::delete('employees/{id}', [EmployeeController::class, 'destroy'])
        ->middleware('permission:employees.delete,employees.manage');
    Route::get('employees/{id}/attendance-summary', [EmployeeController::class, 'attendanceSummary'])
        ->middleware('permission:employees.view,attendance.view,selfservice.view,employees.manage');
    Route::post('employees/{id}/assign-shift', [EmployeeController::class, 'assignShift'])
        ->middleware('permission:shifts.manage,schedules.manage,employees.manage');
    Route::post('employees/{id}/shift-assignments', [EmployeeController::class, 'assignShift'])
        ->middleware('permission:shifts.manage,schedules.manage,employees.manage');

    // Shifts & Schedules
    Route::get('shifts', [ShiftController::class, 'index'])
        ->middleware('permission:schedules.view,schedules.manage,shifts.view,shifts.manage');
    Route::post('shifts', [ShiftController::class, 'store'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::post('shifts/bulk-assign', [ShiftController::class, 'bulkAssign'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::get('shifts/{id}', [ShiftController::class, 'show'])
        ->middleware('permission:schedules.view,schedules.manage,shifts.view,shifts.manage');
    Route::put('shifts/{id}', [ShiftController::class, 'update'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::delete('shifts/{id}', [ShiftController::class, 'destroy'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::post('shifts/{id}/assign', [ShiftController::class, 'assign'])
        ->middleware('permission:schedules.manage,shifts.manage');

    // Holiday Calendar
    Route::get('holidays', [HolidayController::class, 'index'])
        ->middleware('permission:schedules.view,schedules.manage,shifts.view,shifts.manage');
    Route::post('holidays/sync-public', [HolidayController::class, 'syncPublic'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::post('holidays', [HolidayController::class, 'store'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::get('holidays/{id}', [HolidayController::class, 'show'])
        ->middleware('permission:schedules.view,schedules.manage,shifts.view,shifts.manage');
    Route::put('holidays/{id}', [HolidayController::class, 'update'])
        ->middleware('permission:schedules.manage,shifts.manage');
    Route::delete('holidays/{id}', [HolidayController::class, 'destroy'])
        ->middleware('permission:schedules.manage,shifts.manage');

    // Attendance Processing & Records
    Route::get('attendance/daily', [AttendanceController::class, 'daily'])->middleware('permission:attendance.view');
    Route::get('attendance/records', [AttendanceController::class, 'records'])->middleware('permission:attendance.view');
    Route::get('attendance/punches', [AttendanceController::class, 'punches'])->middleware('permission:attendance.view');
    Route::post('attendance/manual-entry', [AttendanceController::class, 'manualEntry'])->middleware('permission:attendance.manage');
    Route::post('attendance/punch', [AttendanceController::class, 'manualEntry'])->middleware('permission:attendance.manage');
    Route::put('attendance/{id}/override', [AttendanceController::class, 'override'])->middleware('permission:attendance.manage');
    Route::post('attendance/finalize-daily', [AttendanceController::class, 'finalizeDaily'])->middleware('permission:attendance.manage');

    // Leave Management
    Route::get('leave-types', [LeaveController::class, 'listLeaveTypes'])->middleware('permission:leaves.view,leaves.apply,selfservice.view');
    Route::post('leave-types', [LeaveController::class, 'storeLeaveType'])->middleware('permission:leaves.manage');
    Route::get('leave-types/{id}', [LeaveController::class, 'showLeaveType'])->middleware('permission:leaves.view');
    Route::put('leave-types/{id}', [LeaveController::class, 'updateLeaveType'])->middleware('permission:leaves.manage');
    Route::delete('leave-types/{id}', [LeaveController::class, 'destroyLeaveType'])->middleware('permission:leaves.manage');

    Route::get('leave-balances', [LeaveController::class, 'listBalances'])->middleware('permission:leaves.view,leaves.apply,selfservice.view');
    Route::post('leave-balances/allocate', [LeaveController::class, 'allocateBalance'])->middleware('permission:leaves.manage');

    Route::get('leave-requests', [LeaveController::class, 'listRequests'])->middleware('permission:leaves.view,leaves.apply,selfservice.view');
    Route::post('leave-requests', [LeaveController::class, 'storeRequest'])->middleware('permission:leaves.apply,leaves.manage');
    Route::put('leave-requests/{id}/approve', [LeaveController::class, 'approveRequest'])->middleware('permission:leaves.approve,leaves.manage');
    Route::put('leave-requests/{id}/reject', [LeaveController::class, 'rejectRequest'])->middleware('permission:leaves.approve,leaves.manage');
    Route::match(['post', 'put'], 'leave-requests/{id}/cancel', [LeaveController::class, 'cancelRequest'])->middleware('permission:leaves.apply,leaves.manage');

    // Attendance Regularization (Self-Service & Manager Approvals)
    Route::get('regularization-requests', [RegularizationController::class, 'index'])->middleware('permission:selfservice.view,attendance.view');
    Route::post('regularization-requests', [RegularizationController::class, 'store'])->middleware('permission:selfservice.view,attendance.view');
    Route::put('regularization-requests/{id}/approve', [RegularizationController::class, 'approve'])->middleware('permission:attendance.approve,attendance.manage');
    Route::put('regularization-requests/{id}/reject', [RegularizationController::class, 'reject'])->middleware('permission:attendance.approve,attendance.manage');
    Route::match(['post', 'put'], 'regularization-requests/{id}/cancel', [RegularizationController::class, 'cancel'])->middleware('permission:selfservice.view,attendance.view,attendance.manage');

    // Visitor Management System
    Route::get('visitors/search', [VisitorController::class, 'search'])->middleware('permission:visitors.view,visitors.checkin,visitors.manage');
    Route::get('visitors', [VisitorController::class, 'index'])->middleware('permission:visitors.view');
    Route::post('visitors', [VisitorController::class, 'store'])->middleware('permission:visitors.manage,visitors.checkin');
    Route::get('visitors/{id}/history', [VisitorController::class, 'history'])->middleware('permission:visitors.view');
    Route::get('visitors/{id}', [VisitorController::class, 'show'])->middleware('permission:visitors.view');
    Route::put('visitors/{id}', [VisitorController::class, 'update'])->middleware('permission:visitors.manage');
    Route::post('visitors/{id}/block', [VisitorController::class, 'block'])->middleware('permission:visitors.manage');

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

    // In-App Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->middleware('permission:selfservice.view,attendance.view');
    Route::put('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->middleware('permission:selfservice.view,attendance.view');
    Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->middleware('permission:selfservice.view,attendance.view');

    // External Notification Channels (Discord, Telegram, Slack, Teams, Webhook)
    Route::get('notification-channels', [\App\Http\Controllers\NotificationChannelController::class, 'index'])
        ->middleware('permission:settings.view,settings.manage');
    Route::post('notification-channels', [\App\Http\Controllers\NotificationChannelController::class, 'store'])
        ->middleware('permission:settings.manage');
    Route::put('notification-channels/{id}', [\App\Http\Controllers\NotificationChannelController::class, 'update'])
        ->middleware('permission:settings.manage');
    Route::delete('notification-channels/{id}', [\App\Http\Controllers\NotificationChannelController::class, 'destroy'])
        ->middleware('permission:settings.manage');
    Route::post('notification-channels/{id}/test', [\App\Http\Controllers\NotificationChannelController::class, 'test'])
        ->middleware('permission:settings.manage');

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

    // Attendance & Analytical Reports
    Route::get('reports/attendance/daily', [ReportController::class, 'dailyAttendance'])->middleware('permission:reports.view');
    Route::get('reports/attendance/monthly', [ReportController::class, 'monthlyAttendance'])->middleware('permission:reports.view');
    Route::get('reports/attendance/department', [ReportController::class, 'departmentAttendance'])->middleware('permission:reports.view');
    Route::get('reports/export', [ReportController::class, 'export'])->middleware('permission:reports.export,reports.view');

    // Payroll Policies, Cut-Off Preview & Attendance Summary / Export
    Route::get('payroll/policies', [PayrollPolicyController::class, 'index'])
        ->middleware('permission:payroll.view,payroll.manage,settings.view,reports.payroll,reports.view');
    Route::post('payroll/policies', [PayrollPolicyController::class, 'store'])
        ->middleware('permission:payroll.manage,settings.manage');
    Route::put('payroll/policies/{id}', [PayrollPolicyController::class, 'update'])
        ->middleware('permission:payroll.manage,settings.manage');
    Route::get('payroll/cycles/preview', [PayrollPolicyController::class, 'previewCycles'])
        ->middleware('permission:payroll.view,payroll.manage,settings.view,reports.payroll,reports.view');
    Route::get('payroll/attendance-summary', [PayrollExportController::class, 'attendanceSummary'])
        ->middleware('permission:payroll.view,reports.payroll,reports.view');
    Route::get('payroll/export', [PayrollExportController::class, 'export'])
        ->middleware('permission:payroll.view,reports.payroll,reports.view');

    // Payroll Groups
    Route::get('payroll/groups', [PayrollPolicyController::class, 'listGroups'])
        ->middleware('permission:payroll.view,payroll.manage,settings.view');
    Route::post('payroll/groups', [PayrollPolicyController::class, 'storeGroup'])
        ->middleware('permission:payroll.manage,settings.manage');
    Route::put('payroll/groups/{id}', [PayrollPolicyController::class, 'updateGroup'])
        ->middleware('permission:payroll.manage,settings.manage');
    Route::delete('payroll/groups/{id}', [PayrollPolicyController::class, 'destroyGroup'])
        ->middleware('permission:payroll.manage,settings.manage');

    // Compensation Profiles & Pay Components
    Route::get('payroll/compensation-profiles', [CompensationProfileController::class, 'index'])
        ->middleware('permission:payroll.view,payroll.manage');
    Route::post('payroll/compensation-profiles', [CompensationProfileController::class, 'store'])
        ->middleware('permission:payroll.manage');
    Route::put('payroll/compensation-profiles/{id}', [CompensationProfileController::class, 'update'])
        ->middleware('permission:payroll.manage');

    Route::get('payroll/pay-components', [PayComponentController::class, 'index'])
        ->middleware('permission:payroll.view,payroll.manage');
    Route::post('payroll/pay-components', [PayComponentController::class, 'store'])
        ->middleware('permission:payroll.manage');
    Route::get('payroll/pay-components/{id}', [PayComponentController::class, 'show'])
        ->middleware('permission:payroll.view,payroll.manage');
    Route::put('payroll/pay-components/{id}', [PayComponentController::class, 'update'])
        ->middleware('permission:payroll.manage');
    Route::delete('payroll/pay-components/{id}', [PayComponentController::class, 'destroy'])
        ->middleware('permission:payroll.manage');

    Route::get('payroll/employee-pay-components', [PayComponentController::class, 'listEmployeeAssignments'])
        ->middleware('permission:payroll.view,payroll.manage');
    Route::post('payroll/employee-pay-components', [PayComponentController::class, 'assignEmployee'])
        ->middleware('permission:payroll.manage');
    Route::delete('payroll/employee-pay-components/{id}', [PayComponentController::class, 'removeEmployeeAssignment'])
        ->middleware('permission:payroll.manage');

    // Payroll Adjustments
    Route::get('payroll/adjustments', [PayrollAdjustmentController::class, 'index'])
        ->middleware('permission:payroll.view,payroll.manage');
    Route::post('payroll/adjustments', [PayrollAdjustmentController::class, 'store'])
        ->middleware('permission:payroll.manage');
    Route::post('payroll/adjustments/{id}/void', [PayrollAdjustmentController::class, 'void'])
        ->middleware('permission:payroll.manage');

    // Payroll Runs & Ledger Lifecycle
    Route::get('payroll/runs', [PayrollRunController::class, 'index'])
        ->middleware('permission:payroll.view');
    Route::post('payroll/runs', [PayrollRunController::class, 'store'])
        ->middleware('permission:payroll.manage');
    Route::get('payroll/runs/{id}', [PayrollRunController::class, 'show'])
        ->middleware('permission:payroll.view');
    Route::post('payroll/runs/{id}/compute', [PayrollRunController::class, 'compute'])
        ->middleware('permission:payroll.manage');
    Route::post('payroll/runs/{id}/review', [PayrollRunController::class, 'review'])
        ->middleware('permission:payroll.manage');
    Route::post('payroll/runs/{id}/approve', [PayrollRunController::class, 'approve'])
        ->middleware('permission:payroll.approve');
    Route::post('payroll/runs/{id}/reopen', [PayrollRunController::class, 'reopen'])
        ->middleware('permission:payroll.manage,payroll.approve');
    Route::post('payroll/runs/{id}/finalize', [PayrollRunController::class, 'finalize'])
        ->middleware('permission:payroll.finalize');
    Route::post('payroll/runs/{id}/mark-paid', [PayrollRunController::class, 'markPaid'])
        ->middleware('permission:payroll.finalize');
    Route::post('payroll/runs/{id}/void', [PayrollRunController::class, 'void'])
        ->middleware('permission:payroll.finalize');
    Route::get('payroll/runs/{id}/items', [PayrollRunController::class, 'items'])
        ->middleware('permission:payroll.view');
    Route::get('payroll/runs/{id}/export', [PayrollRunController::class, 'export'])
        ->middleware('permission:payroll.view,reports.payroll');

    // Overtime Requests
    Route::get('overtime-requests', [OvertimeRequestController::class, 'index'])
        ->middleware('permission:selfservice.view,attendance.view');
    Route::post('overtime-requests', [OvertimeRequestController::class, 'store'])
        ->middleware('permission:selfservice.view,attendance.manage');
    Route::put('overtime-requests/{id}/approve', [OvertimeRequestController::class, 'approve'])
        ->middleware('permission:attendance.approve,attendance.manage');
    Route::put('overtime-requests/{id}/reject', [OvertimeRequestController::class, 'reject'])
        ->middleware('permission:attendance.approve,attendance.manage');

    // Payslips (HR & Self-Service)
    Route::get('payslips', [PayslipController::class, 'index'])
        ->middleware('permission:payroll.view,payslips.view_own');
    Route::get('payslips/{id}', [PayslipController::class, 'show'])
        ->middleware('permission:payroll.view,payslips.view_own');
    Route::get('payslips/{id}/download', [PayslipController::class, 'download'])
        ->middleware('permission:payroll.view,payslips.view_own');

    // Sync Tasks Outbox
    Route::get('sync-tasks', [SyncTaskController::class, 'index'])->middleware('permission:devices.manage');
    Route::post('sync-tasks/retry-failed', [SyncTaskController::class, 'retryFailed'])->middleware('permission:personnel.sync,devices.manage');
    Route::post('sync-tasks/{syncTask}/retry', [SyncTaskController::class, 'retry'])->middleware('permission:personnel.sync,devices.manage');
});

/*
|--------------------------------------------------------------------------
| Tier 4: Secure Media Streaming (Signed URL OR Authenticated Bearer) (SEC-14)
|--------------------------------------------------------------------------
*/
Route::get('media/{path}', function (\Illuminate\Http\Request $request, string $path, \App\Services\ImageStorageService $storage) {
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

