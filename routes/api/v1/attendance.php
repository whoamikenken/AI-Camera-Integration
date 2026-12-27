<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\OvertimeRequestController;
use App\Http\Controllers\RegularizationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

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
    Route::post('employees/{id}/offboard', [EmployeeController::class, 'offboard'])
        ->middleware('permission:employees.edit,employees.delete,employees.manage');
    Route::post('employees/{id}/rehire', [EmployeeController::class, 'rehire'])
        ->middleware('permission:employees.edit,employees.create,employees.manage');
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

    // Overtime Requests
    Route::get('overtime-requests', [OvertimeRequestController::class, 'index'])
        ->middleware('permission:selfservice.view,attendance.view');
    Route::post('overtime-requests', [OvertimeRequestController::class, 'store'])
        ->middleware('permission:selfservice.view,attendance.manage');
    Route::put('overtime-requests/{id}/approve', [OvertimeRequestController::class, 'approve'])
        ->middleware('permission:attendance.approve,attendance.manage');
    Route::put('overtime-requests/{id}/reject', [OvertimeRequestController::class, 'reject'])
        ->middleware('permission:attendance.approve,attendance.manage');
    Route::match(['post', 'put'], 'overtime-requests/{id}/cancel', [OvertimeRequestController::class, 'cancel'])
        ->middleware('permission:selfservice.view,attendance.approve,attendance.manage');

    // Attendance & Analytical Reports
    Route::get('reports/attendance/daily', [ReportController::class, 'dailyAttendance'])->middleware('permission:reports.view');
    Route::get('reports/attendance/monthly', [ReportController::class, 'monthlyAttendance'])->middleware('permission:reports.view');
    Route::get('reports/attendance/department', [ReportController::class, 'departmentAttendance'])->middleware('permission:reports.view');
    Route::get('reports/export', [ReportController::class, 'export'])->middleware('permission:reports.export,reports.view');
});
