<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignShiftRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Jobs\BulkPersonnelSyncJob;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Personnel;
use App\Services\EmployeeOffboardingService;
use App\Services\ImageStorageService;
use App\Services\PayrollCycleService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = Employee::with([
            'personnel:id,customize_id,person_uuid,name,person_type,tel_num,photo_path,revoked_at,revocation_reason',
            'user:id,name,email,is_active',
            'department:id,name',
            'designation:id,name',
            'location:id,name',
            'shift:id,name,shift_start,shift_end',
            'manager:id,first_name,last_name',
            'reportingManager:id,first_name,last_name',
        ]);

        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('status')) {
            $query->where('employment_status', $request->query('status'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->query('department_id'));
        }

        if ($request->filled('designation_id')) {
            $query->where('designation_id', $request->query('designation_id'));
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', $request->query('location_id'));
        }

        if ($request->filled('shift_id')) {
            $query->where('shift_id', $request->query('shift_id'));
        }

        if ($request->filled('employment_type')) {
            $query->where('employment_type', $request->query('employment_type'));
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('first_name', $like, "%{$search}%")
                  ->orWhere('last_name', $like, "%{$search}%")
                  ->orWhere('employee_code', $like, "%{$search}%")
                  ->orWhere('work_email', $like, "%{$search}%")
                  ->orWhere('phone', $like, "%{$search}%");
            });
        }

        if ($request->boolean('all')) {
            return response()->json([
                'data' => $query->orderBy('first_name')->limit(1000)->get(),
            ]);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 1000);
        $employees = $query->orderBy('first_name')->paginate($perPage);

        return response()->json($employees);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to create employees in another organization.'], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        if (empty($validated['employment_status'])) {
            $validated['employment_status'] = 'active';
        }

        DB::beginTransaction();
        try {
            $imageStorage = app(ImageStorageService::class);
            $storedPath = null;
            $storedBase64 = $validated['photo_base64'] ?? null;

            if ($request->hasFile('photo')) {
                $stored = $imageStorage->storeUploadedImage($request->file('photo'), 'personnel');
                $storedPath = $stored['path'];
                $storedBase64 = $stored['base64'];
            } elseif (! empty($validated['photo_base64'])) {
                $stored = $imageStorage->storeFromBase64($validated['photo_base64'], 'personnel');
                if ($stored) {
                    $storedPath = $stored['path'];
                }
            }

            $finalPhotoPath = $storedPath ?? $validated['photo_path'] ?? $validated['avatar'] ?? null;

            // 1-to-1 Biometric Bridge: Auto-provision Personnel entity if not provided
            if (empty($validated['personnel_id'])) {
                $personnel = Personnel::create([
                    'name' => trim("{$validated['first_name']} " . ($validated['last_name'] ?? '')),
                    'person_type' => in_array($validated['employment_status'], ['suspended', 'terminated', 'resigned']) ? 1 : 0,
                    'tel_num' => $validated['phone'] ?? null,
                    'photo_base64' => $storedBase64,
                    'photo_path' => $finalPhotoPath,
                    'notes' => "Employee: {$validated['employee_code']}",
                ]);
                $validated['personnel_id'] = $personnel->id;
            } elseif ($storedPath || $storedBase64) {
                $existingPersonnel = Personnel::find($validated['personnel_id']);
                if ($existingPersonnel) {
                    $existingPersonnel->update(array_filter([
                        'photo_base64' => $storedBase64,
                        'photo_path' => $finalPhotoPath,
                    ], fn ($v) => $v !== null));
                }
            }

            if ($finalPhotoPath) {
                $validated['avatar'] = $finalPhotoPath;
            }

            unset($validated['photo_base64'], $validated['photo_path'], $validated['photo']);

            $employee = Employee::create($validated);
            $employee->load(['personnel', 'department', 'designation', 'location', 'shift', 'manager', 'reportingManager']);

            DB::commit();

            return response()->json([
                'message' => 'Employee created successfully.',
                'data' => $employee,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $employee = Employee::with([
            'personnel',
            'department',
            'designation',
            'location',
            'shift',
            'manager',
            'reportingManager',
            'directReports',
            'user',
            'shiftAssignments.shift',
        ])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        return response()->json(['data' => $employee]);
    }

    public function update(UpdateEmployeeRequest $request, int $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to move employee to another organization.'], 403);
            }
        }

        DB::beginTransaction();
        try {
            $imageStorage = app(ImageStorageService::class);
            $storedPath = null;
            $storedBase64 = $validated['photo_base64'] ?? null;

            if ($request->hasFile('photo')) {
                $stored = $imageStorage->storeUploadedImage($request->file('photo'), 'personnel');
                $storedPath = $stored['path'];
                $storedBase64 = $stored['base64'];
            } elseif (! empty($validated['photo_base64'])) {
                $stored = $imageStorage->storeFromBase64($validated['photo_base64'], 'personnel');
                if ($stored) {
                    $storedPath = $stored['path'];
                }
            }

            if ($storedPath) {
                $validated['avatar'] = $storedPath;
            }

            // Update biometric personnel record if linked
            if ($employee->personnel) {
                $personnelUpdates = [];
                if (isset($validated['first_name']) || isset($validated['last_name'])) {
                    $fn = $validated['first_name'] ?? $employee->first_name;
                    $ln = $validated['last_name'] ?? $employee->last_name;
                    $personnelUpdates['name'] = trim("{$fn} {$ln}");
                }
                if (isset($validated['phone'])) {
                    $personnelUpdates['tel_num'] = $validated['phone'];
                }
                if (! empty($storedBase64)) {
                    $personnelUpdates['photo_base64'] = $storedBase64;
                }
                if ($storedPath || ! empty($validated['photo_path']) || ! empty($validated['avatar'])) {
                    $personnelUpdates['photo_path'] = $storedPath ?? $validated['photo_path'] ?? $validated['avatar'];
                }
                if (isset($validated['employment_status'])) {
                    $personnelUpdates['person_type'] = in_array($validated['employment_status'], ['suspended', 'terminated', 'resigned']) ? 1 : 0;
                }

                if (! empty($personnelUpdates)) {
                    $employee->personnel->update($personnelUpdates);
                }
            }

            unset($validated['photo_base64'], $validated['photo_path'], $validated['photo']);

            $previousStatus = $employee->employment_status;
            $employee->update($validated);
            $employee->load(['personnel', 'department', 'designation', 'location', 'shift', 'manager', 'reportingManager']);

            DB::commit();

            $newStatus = $employee->employment_status;
            if ($previousStatus !== $newStatus && in_array($newStatus, ['suspended', 'resigned', 'terminated'], true)) {
                $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
                \App\Services\NotificationService::notifyRoles(
                    ['super-admin', 'admin', 'hr-manager'],
                    "Employee Status Changed: " . ucfirst($newStatus),
                    "{$empName} was marked {$newStatus}. Verify biometric camera access has been revoked.",
                    'warning',
                    'personnel',
                    '#employees',
                    ['employee_id' => $employee->id, 'status' => $newStatus]
                );
            }

            return response()->json([
                'message' => 'Employee updated successfully.',
                'data' => $employee,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        DB::beginTransaction();
        try {
            $employee->delete(); // Triggers EmployeeObserver::deleting to cascade delete personnel, telemetry access logs, punches, and dispatch MQTT edge de-provisioning

            DB::commit();

            return response()->json([
                'message' => 'Employee, personnel, and telemetry data deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function offboard(Request $request, int $id, EmployeeOffboardingService $offboardingService): JsonResponse
    {
        $employee = Employee::with(['personnel', 'user'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        if ($employee->user_id && $request->user() && (int) $employee->user_id === (int) $request->user()->id) {
            return response()->json(['message' => 'You cannot offboard your own active account.'], 422);
        }

        $validated = $request->validate([
            'employment_status' => 'nullable|string|in:terminated,resigned,suspended',
            'reason' => 'nullable|string|max:255',
            'date_of_leaving' => 'nullable|date',
        ]);

        $result = $offboardingService->offboard(
            employee: $employee,
            status: $validated['employment_status'] ?? 'terminated',
            reason: $validated['reason'] ?? null,
            dateOfLeaving: $validated['date_of_leaving'] ?? null
        );

        return response()->json([
            'message' => 'Employee offboarded and biometric revocation dispatched.',
            'data' => $result['employee'],
            'checklist' => $result['checklist'],
        ]);
    }

    public function rehire(Request $request, int $id, EmployeeOffboardingService $offboardingService): JsonResponse
    {
        $employee = Employee::withTrashed()->with(['personnel', 'user'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $validated = $request->validate([
            'date_of_joining' => 'nullable|date',
            'reason' => 'nullable|string|max:255',
            'access_group_ids' => 'nullable|array',
            'access_group_ids.*' => 'integer|exists:access_groups,id',
        ]);

        $result = $offboardingService->rehire(
            employee: $employee,
            dateOfJoining: $validated['date_of_joining'] ?? null,
            reason: $validated['reason'] ?? null,
            accessGroupIds: $validated['access_group_ids'] ?? null
        );

        return response()->json([
            'message' => 'Employee rehired and biometric re-provisioning dispatched.',
            'data' => $result['employee'],
            'checklist' => $result['checklist'],
        ]);
    }

    public function attendanceSummary(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $canViewAny = $user->hasRole(['super-admin', 'admin', 'hr-manager', 'manager'])
                || $user->hasPermission(['employees.manage', 'employees.view', 'attendance.view']);

            if (!$canViewAny) {
                $userEmployeeId = $user->employee?->id;
                if (!$userEmployeeId || (int) $userEmployeeId !== (int) $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized. You may only view your own attendance summary.',
                    ], 403);
                }
            }
        }

        $employee = Employee::with('personnel')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        if ($request->filled('cutoff_sequence') && ! $request->filled('from') && ! $request->filled('to')) {
            $cycleType = (string) $request->query('cycle_type', 'bi-monthly');
            $month = (int) $request->query('month', Carbon::now()->month);
            $year = (int) $request->query('year', Carbon::now()->year);
            $seq = (int) $request->query('cutoff_sequence', 1);
            $resolved = app(PayrollCycleService::class)->resolvePeriod($cycleType, $year, $month, $seq);
            $from = Carbon::parse($resolved['period_start'])->startOfDay();
            $to = Carbon::parse($resolved['period_end'])->endOfDay();
        } else {
            $from = $request->query('from')
                ? Carbon::parse($request->query('from'))->startOfDay()
                : ($request->query('month') ? Carbon::parse($request->query('month') . '-01')->startOfMonth() : Carbon::now()->startOfMonth());

            $to = $request->query('to')
                ? Carbon::parse($request->query('to'))->endOfDay()
                : ($request->query('month') ? Carbon::parse($request->query('month') . '-01')->endOfMonth() : Carbon::now()->endOfMonth());
        }

        $shiftAssignments = $employee->shiftAssignments()
            ->where('effective_from', '<=', $to->toDateString())
            ->where(function ($q) use ($from) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>=', $from->toDateString());
            })
            ->orderBy('effective_from', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $totalWorkingDays = 0;
        $current = $from->copy();
        while ($current->lte($to)) {
            if (!$employee->isRestDay($current, $shiftAssignments) && !$employee->isHoliday($current)) {
                $totalWorkingDays++;
            }
            $current->addDay();
        }

        $presentDays = 0;
        $absentDays = 0;
        $lateDays = 0;
        $halfDays = 0;
        $onLeaveDays = 0;
        $totalWorkHours = 0.0;
        $totalOvertimeHours = 0.0;
        $recentPunches = [];

        $records = DB::table('attendance_records')
            ->where('employee_id', $employee->id)
            ->whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->get();

        foreach ($records as $record) {
            if (in_array($record->status, ['present', 'late', 'early_out', 'late_and_early_out'])) {
                $presentDays++;
            } elseif ($record->status === 'absent') {
                $absentDays++;
            } elseif ($record->status === 'half_day') {
                $halfDays++;
            } elseif ($record->status === 'on_leave') {
                $onLeaveDays++;
            }

            if (!empty($record->is_late)) {
                $lateDays++;
            }

            $totalWorkHours += (float) ($record->total_work_hours ?? 0);
            $totalOvertimeHours += (float) ($record->overtime_hours ?? 0);
        }

        $recentPunches = DB::table('attendance_punches')
            ->where('employee_id', $employee->id)
            ->whereBetween('punch_time', [$from, $to])
            ->orderBy('punch_time', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'employee_id' => $employee->id,
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'total_working_days' => $totalWorkingDays,
            'present_days' => $presentDays,
            'absent_days' => $absentDays,
            'late_days' => $lateDays,
            'half_days' => $halfDays,
            'on_leave_days' => $onLeaveDays,
            'total_work_hours' => round($totalWorkHours, 2),
            'total_overtime_hours' => round($totalOvertimeHours, 2),
            'recent_punches' => $recentPunches,
        ]);
    }

    public function assignShift(AssignShiftRequest $request, int $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $validated = $request->validated();

        $shift = \App\Models\Shift::findOrFail((int) $validated['shift_id']);
        if (! $this->canAccessTenantOrg($request, $shift->organization_id, true)) {
            return response()->json(['message' => 'Unauthorized access to shift outside your organization.'], 403);
        }
        if ($shift->organization_id && $employee->organization_id && (int) $shift->organization_id !== (int) $employee->organization_id) {
            return response()->json(['message' => 'Shift does not belong to the employee\'s organization.'], 422);
        }

        $effFrom = $validated['effective_from'];
        $prevEndDate = Carbon::parse($effFrom)->subDay()->toDateString();

        DB::transaction(function () use ($employee, $validated, $prevEndDate, $request, &$assignment) {
            // Intelligent shift rotation capping: cap previous open-ended assignments
            EmployeeShiftAssignment::where('employee_id', $employee->id)
                ->where('effective_from', '<=', $validated['effective_from'])
                ->whereNull('effective_to')
                ->update(['effective_to' => $prevEndDate]);

            $assignment = EmployeeShiftAssignment::create([
                'employee_id' => $employee->id,
                'shift_id' => $validated['shift_id'],
                'effective_from' => $validated['effective_from'],
                'effective_to' => $validated['effective_to'] ?? null,
                'assigned_days' => $validated['assigned_days'] ?? null,
                'created_by' => $request->user()?->id,
            ]);

            $employee->update(['shift_id' => $validated['shift_id']]);
            app(\App\Services\AttendanceProcessingService::class)->invalidateEmployeeShiftCache($employee->id);
        });

        return response()->json([
            'message' => 'Shift assigned successfully.',
            'data' => $assignment->load('shift'),
        ], 201);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $format = $request->query('format', 'csv');

        $query = Employee::with([
            'department:id,name',
            'designation:id,name',
            'location:id,name',
            'shift:id,name,shift_start,shift_end',
        ])
            ->orderBy('employee_code')
            ->orderBy('id');
        $this->scopeQueryToTenant($query, $request);

        if ($format === 'json') {
            $headers = [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="employees_export_' . date('Y-m-d') . '.json"',
            ];

            $callback = function () use ($query) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, '{"data":[');

                $first = true;
                foreach ($query->lazy(250) as $emp) {
                    if (!$first) {
                        fwrite($handle, ',');
                    }
                    fwrite($handle, json_encode($emp));
                    $first = false;
                }

                fwrite($handle, ']}');
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        $csvQuery = (clone $query)->select([
            'id',
            'employee_code',
            'first_name',
            'last_name',
            'work_email',
            'phone',
            'department_id',
            'designation_id',
            'location_id',
            'shift_id',
            'employment_status',
            'date_of_joining',
        ]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="employees_export_' . date('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($csvQuery) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Employee Code',
                'First Name',
                'Last Name',
                'Work Email',
                'Phone',
                'Department',
                'Designation',
                'Location',
                'Shift',
                'Status',
                'Date of Joining',
            ]);

            foreach ($csvQuery->lazy(250) as $emp) {
                fputcsv($handle, \App\Support\CsvSanitizer::sanitizeRow([
                    $emp->employee_code,
                    $emp->first_name,
                    $emp->last_name,
                    $emp->work_email,
                    $emp->phone,
                    $emp->department?->name,
                    $emp->designation?->name,
                    $emp->location?->name,
                    $emp->shift?->name,
                    $emp->employment_status,
                    $emp->date_of_joining?->format('Y-m-d'),
                ]));
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt',
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);

        if (! is_array($header) || empty($header)) {
            fclose($handle);
            return response()->json(['message' => 'Invalid or empty CSV header.'], 422);
        }

        $header = array_map(fn ($col) => trim((string) $col), $header);
        $headerCount = count($header);
        $orgId = $this->resolveTenantOrganizationId($request);

        $parsedRows = [];
        $errors = [];

        try {
            $rowNum = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $rowNum++;
                if (empty(array_filter($row, fn ($v) => trim((string) $v) !== ''))) {
                    continue;
                }

                if (count($row) !== $headerCount) {
                    return response()->json([
                        'message' => "Import failed: Row {$rowNum}: Column count mismatch (expected {$headerCount}, got " . count($row) . ').',
                    ], 422);
                }

                $data = array_combine($header, $row);
                $employeeCode = trim($data['Employee Code'] ?? $data['employee_code'] ?? '');
                $firstName = trim($data['First Name'] ?? $data['first_name'] ?? '');
                $lastName = trim($data['Last Name'] ?? $data['last_name'] ?? '');
                $email = trim($data['Work Email'] ?? $data['work_email'] ?? $data['email'] ?? '');
                $phone = trim($data['Phone'] ?? $data['phone'] ?? '');

                if (! $employeeCode || ! $firstName) {
                    $errors[] = "Row {$rowNum}: Missing employee_code or first_name";
                    continue;
                }

                $parsedRows[] = [
                    'row_num' => $rowNum,
                    'employee_code' => $employeeCode,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'full_name' => trim("{$firstName} {$lastName}"),
                    'work_email' => $email,
                    'phone' => $phone,
                ];
            }
        } finally {
            fclose($handle);
        }

        if (empty($parsedRows)) {
            return response()->json([
                'message' => 'Successfully imported 0 employees.',
                'imported_count' => 0,
                'errors' => $errors,
            ]);
        }

        // Pre-fetch existing employees by employee_code in chunks (Perf Task 8.11)
        $allCodes = array_values(array_unique(array_column($parsedRows, 'employee_code')));
        $existingByCode = collect();
        foreach (array_chunk($allCodes, 500) as $codeChunk) {
            $found = Employee::with('personnel:id,customize_id,name,tel_num,person_type')
                ->whereIn('employee_code', $codeChunk)
                ->get();
            foreach ($found as $emp) {
                $existingByCode->put($emp->employee_code, $emp);
            }
        }

        // Pre-flight tenant authorization check before committing any chunk
        foreach ($parsedRows as $item) {
            $existing = $existingByCode->get($item['employee_code']);
            if ($existing && ! $this->canAccessTenantOrg($request, $existing->organization_id)) {
                return response()->json([
                    'message' => "Unauthorized to update employee {$item['employee_code']} belonging to another organization.",
                ], 403);
            }
        }

        // Pre-flight unique work_email collision check (both in-CSV and against DB) before committing any chunk
        $emailToCodeInCsv = [];
        foreach ($parsedRows as $item) {
            if ($item['work_email'] === '') {
                continue;
            }
            $emailKey = strtolower($item['work_email']);
            if (isset($emailToCodeInCsv[$emailKey]) && $emailToCodeInCsv[$emailKey] !== $item['employee_code']) {
                return response()->json([
                    'message' => "Import failed: Duplicate work_email '{$item['work_email']}' in CSV at row {$item['row_num']}.",
                ], 422);
            }
            $emailToCodeInCsv[$emailKey] = $item['employee_code'];
        }

        $nonEmptyEmails = array_values(array_unique(array_filter(array_column($parsedRows, 'work_email'), fn ($e) => $e !== '')));
        foreach (array_chunk($nonEmptyEmails, 500) as $emailChunk) {
            $existingEmails = Employee::withTrashed()
                ->whereIn('work_email', $emailChunk)
                ->get(['employee_code', 'work_email']);

            foreach ($existingEmails as $existingEmailRow) {
                $emailKey = strtolower((string) $existingEmailRow->work_email);
                $targetCode = $emailToCodeInCsv[$emailKey] ?? null;
                if ($targetCode !== null && $existingEmailRow->employee_code !== $targetCode) {
                    return response()->json([
                        'message' => "Import failed: Duplicate work_email '{$existingEmailRow->work_email}' already belongs to another employee.",
                    ], 422);
                }
            }
        }

        $imported = 0;
        $syncedPersonnelIds = [];

        try {
            // Process in bounded chunked DB transactions, suppressing per-row PersonnelObserver sync storms
            foreach (array_chunk($parsedRows, 200) as $chunk) {
                DB::transaction(function () use ($chunk, $orgId, &$existingByCode, &$imported, &$syncedPersonnelIds) {
                    // Identify unique employee_codes in this chunk that require a newly provisioned Personnel row
                    $needsPersonnelMeta = [];
                    foreach ($chunk as $item) {
                        $code = $item['employee_code'];
                        if (isset($needsPersonnelMeta[$code])) {
                            continue;
                        }
                        $existing = $existingByCode->get($code);
                        if (! $existing) {
                            $needsPersonnelMeta[$code] = [
                                'name' => mb_substr($item['full_name'], 0, 64),
                                'person_type' => 0,
                                'tel_num' => $item['phone'] !== '' ? mb_substr($item['phone'], 0, 32) : null,
                                'notes' => "Employee: {$code}",
                            ];
                        } elseif (! $existing->personnel_id) {
                            $tel = $item['phone'] !== '' ? $item['phone'] : $existing->phone;
                            $needsPersonnelMeta[$code] = [
                                'name' => mb_substr($item['full_name'], 0, 64),
                                'person_type' => in_array($existing->employment_status, ['suspended', 'terminated', 'resigned']) ? 1 : 0,
                                'tel_num' => $tel ? mb_substr((string) $tel, 0, 32) : null,
                                'notes' => "Employee: {$code}",
                            ];
                        }
                    }

                    $newPersonnelByCode = [];
                    if (! empty($needsPersonnelMeta)) {
                        $neededCount = count($needsPersonnelMeta);
                        $allocatedIds = [];
                        if (DB::getDriverName() === 'pgsql') {
                            $seqRows = DB::select(
                                "SELECT nextval('personnel_customize_id_seq') AS id FROM generate_series(1, ?)",
                                [$neededCount]
                            );
                            foreach ($seqRows as $seqRow) {
                                $allocatedIds[] = (int) $seqRow->id;
                            }
                        } else {
                            $nextId = max(((int) Personnel::max('customize_id')) + 1, 1000);
                            for ($i = 0; $i < $neededCount; $i++) {
                                $allocatedIds[] = $nextId++;
                            }
                        }

                        $now = now();
                        $insertRows = [];
                        $codeByCustomizeId = [];
                        $idx = 0;
                        foreach ($needsPersonnelMeta as $code => $meta) {
                            $cId = $allocatedIds[$idx++];
                            $codeByCustomizeId[$cId] = $code;
                            $insertRows[] = [
                                'customize_id' => $cId,
                                'person_uuid' => (string) Str::uuid(),
                                'name' => $meta['name'],
                                'person_type' => $meta['person_type'],
                                'tel_num' => $meta['tel_num'],
                                'notes' => $meta['notes'],
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        // Bulk insert bypasses PersonnelObserver::created sync storms
                        Personnel::insert($insertRows);

                        $insertedPersonnel = Personnel::query()
                            ->select(['id', 'customize_id', 'name', 'tel_num', 'person_type'])
                            ->whereIn('customize_id', $allocatedIds)
                            ->get();

                        foreach ($insertedPersonnel as $person) {
                            $code = $codeByCustomizeId[(int) $person->customize_id] ?? null;
                            if ($code !== null) {
                                $newPersonnelByCode[$code] = $person;
                            }
                        }
                    }

                    Personnel::withoutEvents(function () use ($chunk, $orgId, $newPersonnelByCode, &$existingByCode, &$imported, &$syncedPersonnelIds) {
                        foreach ($chunk as $item) {
                            $code = $item['employee_code'];
                            $existing = $existingByCode->get($code);

                            if ($existing) {
                                if (! $existing->personnel_id && isset($newPersonnelByCode[$code])) {
                                    $personnel = $newPersonnelByCode[$code];
                                    $existing->personnel_id = $personnel->id;
                                    $existing->setRelation('personnel', $personnel);
                                } elseif ($existing->personnel) {
                                    $existing->personnel->update([
                                        'name' => mb_substr($item['full_name'], 0, 64),
                                        'tel_num' => $item['phone'] !== '' ? mb_substr($item['phone'], 0, 32) : $existing->personnel->tel_num,
                                    ]);
                                }

                                $existing->fill([
                                    'first_name' => $item['first_name'],
                                    'last_name' => $item['last_name'] !== '' ? $item['last_name'] : null,
                                    'work_email' => $item['work_email'] !== '' ? $item['work_email'] : $existing->work_email,
                                    'phone' => $item['phone'] !== '' ? $item['phone'] : $existing->phone,
                                ]);
                                $existing->save();

                                if ($existing->personnel_id) {
                                    $syncedPersonnelIds[(int) $existing->personnel_id] = true;
                                }
                            } else {
                                $personnel = $newPersonnelByCode[$code];
                                $employee = new Employee([
                                    'organization_id' => $orgId,
                                    'personnel_id' => $personnel->id,
                                    'employee_code' => $code,
                                    'first_name' => $item['first_name'],
                                    'last_name' => $item['last_name'] !== '' ? $item['last_name'] : null,
                                    'work_email' => $item['work_email'] !== '' ? $item['work_email'] : null,
                                    'phone' => $item['phone'] !== '' ? $item['phone'] : null,
                                    'employment_status' => 'active',
                                ]);
                                $employee->setRelation('personnel', $personnel);
                                $employee->save();

                                $existingByCode->put($code, $employee);
                                $syncedPersonnelIds[(int) $personnel->id] = true;
                            }

                            $imported++;
                        }
                    });
                });
            }
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Import failed: ' . $e->getMessage()], 422);
        }

        // Dispatch a single BulkPersonnelSyncJob after commit instead of N per-row SyncPersonnelJob dispatches
        if (! empty($syncedPersonnelIds)) {
            BulkPersonnelSyncJob::dispatch(array_keys($syncedPersonnelIds), null, 'sync');
        }

        return response()->json([
            'message' => "Successfully imported {$imported} employees.",
            'imported_count' => $imported,
            'errors' => $errors,
        ]);
    }
}
