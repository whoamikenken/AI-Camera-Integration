<?php

use App\Http\Controllers\CompensationProfileController;
use App\Http\Controllers\PayComponentController;
use App\Http\Controllers\PayrollAdjustmentController;
use App\Http\Controllers\PayrollExportController;
use App\Http\Controllers\PayrollPolicyController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PayslipController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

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
    Route::post('payroll/runs/{id}/distribute-payslips', [PayrollRunController::class, 'distributePayslips'])
        ->middleware('permission:payroll.finalize,payroll.manage');
    Route::get('payroll/runs/{id}/export/bank-disbursement', [PayrollRunController::class, 'exportBankDisbursement'])
        ->middleware('permission:payroll.view,payroll.finalize,reports.payroll');
    Route::get('payroll/reports/statutory-remittance', [PayrollRunController::class, 'exportStatutoryRemittance'])
        ->middleware('permission:payroll.view,payroll.finalize,reports.payroll');

    // Payslips (HR & Self-Service)
    Route::get('payslips', [PayslipController::class, 'index'])
        ->middleware('permission:payroll.view,payslips.view_own');
    Route::get('payslips/{id}', [PayslipController::class, 'show'])
        ->middleware('permission:payroll.view,payslips.view_own');
    Route::get('payslips/{id}/download', [PayslipController::class, 'download'])
        ->middleware('permission:payroll.view,payslips.view_own');
});
