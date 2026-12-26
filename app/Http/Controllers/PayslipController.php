<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use App\Services\PayslipPdfService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class PayslipController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(private readonly PayslipPdfService $pdfService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user && ($user->hasRole(['super-admin', 'admin']) || $user->hasPermission('payroll.view'));

        $query = Payslip::with([
            'employee:id,organization_id,department_id,employee_code,first_name,last_name',
            'employee.department:id,name',
            'payrollRun:id,run_code,cycle_type,status,pay_date',
        ]);

        if ($canViewAll) {
            $this->scopeRelationToTenant($query, $request);
            if ($request->filled('employee_id')) {
                $query->where('employee_id', (int) $request->query('employee_id'));
            }
        } else {
            $empId = $user?->employee?->id;
            if (! $empId) {
                return response()->json(['data' => [], 'total' => 0]);
            }
            $query->where('employee_id', $empId);
        }

        if ($request->filled('payroll_run_id')) {
            $query->where('payroll_run_id', (int) $request->query('payroll_run_id'));
        }

        if ($request->filled('year')) {
            $query->whereYear('period_end', (int) $request->query('year'));
        }

        $perPage = (int) $request->query('per_page', 20);

        return response()->json($query->orderByDesc('period_end')->orderByDesc('id')->paginate($perPage));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $payslip = Payslip::with(['employee:id,organization_id,user_id,employee_code,first_name,last_name', 'payrollRun:id,run_code,status'])
            ->findOrFail($id);

        if (! $this->canAccessPayslip($request, $payslip)) {
            return response()->json(['message' => 'You are not authorized to view this payslip.'], 403);
        }

        $user = $request->user();
        if ($user && $payslip->employee && (int) $payslip->employee->user_id === (int) $user->id && $payslip->viewed_at === null) {
            $payslip->update(['viewed_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'data' => $payslip,
        ]);
    }

    public function download(Request $request, int $id): Response|JsonResponse
    {
        $payslip = Payslip::with(['employee:id,organization_id,user_id,employee_code,first_name,last_name', 'payrollRun'])
            ->findOrFail($id);

        if (! $this->canAccessPayslip($request, $payslip)) {
            return response()->json(['message' => 'You are not authorized to download this payslip.'], 403);
        }

        $user = $request->user();
        if ($user && $payslip->employee && (int) $payslip->employee->user_id === (int) $user->id && $payslip->viewed_at === null) {
            $payslip->update(['viewed_at' => now()]);
        }

        $binary = null;
        if ($payslip->pdf_storage_path && Storage::disk('local')->exists($payslip->pdf_storage_path)) {
            $binary = Storage::disk('local')->get($payslip->pdf_storage_path);
        }

        if ($binary === null) {
            $binary = $this->pdfService->renderPdfBinary($payslip);
        }

        if ($binary !== null) {
            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="payslip_' . $payslip->payslip_number . '.pdf"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $html = $this->pdfService->renderHtml($payslip);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="payslip_' . $payslip->payslip_number . '.html"',
        ]);
    }

    private function canAccessPayslip(Request $request, Payslip $payslip): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole(['super-admin', 'admin']) || $user->hasPermission('payroll.view')) {
            return $this->canAccessTenantOrg($request, $payslip->employee?->organization_id);
        }

        $userEmpId = $user->employee?->id;

        return $userEmpId !== null && (int) $payslip->employee_id === (int) $userEmpId;
    }
}
