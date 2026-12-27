<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkDeletePersonnelRequest;
use App\Http\Requests\BulkSyncPersonnelRequest;
use App\Http\Requests\StorePersonnelRequest;
use App\Http\Requests\UpdatePersonnelRequest;
use App\Jobs\SyncPersonnelJob;
use App\Models\Personnel;
use App\Services\DataErasureService;
use App\Services\ImageStorageService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonnelController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(protected ImageStorageService $storageService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Personnel::query()
            ->select([
                'id', 'customize_id', 'person_uuid', 'name', 'person_type',
                'gender', 'id_card', 'tel_num', 'address', 'native', 'notes',
                'mj_card_no', 'mj_card_from', 'birthday', 'photo_path',
                'temp_valid', 'valid_begin', 'valid_end', 'effect_number',
                'revoked_at', 'revocation_reason',
                'biometric_consent_at', 'biometric_consent_version',
                'created_at', 'updated_at',
            ])
            ->with(['employee:id,personnel_id,organization_id,employee_code,first_name,last_name,department_id,designation_id']);

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->where(function ($q) use ($tenantOrgId) {
                $q->whereHas('employee', fn ($eq) => $eq->where('organization_id', $tenantOrgId))
                    ->orWhereDoesntHave('employee');
            });
        }

        if ($search = trim((string) $request->input('search'))) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "{$search}%")
                  ->orWhere('id_card', $like, "{$search}%")
                  ->orWhere('tel_num', $like, "{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('customize_id', (int) $search);
                }
            });
        }

        if ($request->filled('person_type')) {
            $query->where('person_type', (int) $request->input('person_type'));
        }

        if ($request->filled('temp_valid')) {
            $query->where('temp_valid', (int) $request->input('temp_valid'));
        }

        if ($request->boolean('all')) {
            return response()->json([
                'success' => true,
                'data' => $query->orderBy('id', 'desc')->limit(1000)->get(),
            ]);
        }

        $personnel = $query->orderBy('id', 'desc')->paginate($request->input('per_page', 15));

        return response()->json($personnel);
    }

    public function store(StorePersonnelRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('photo')) {
            $stored = $this->storageService->storeUploadedImage($request->file('photo'));
            $validated['photo_path'] = $stored['path'];
            $validated['photo_base64'] = $stored['base64'];
        } elseif (!empty($validated['photo_base64']) && str_starts_with($validated['photo_base64'], 'data:image')) {
            $stored = $this->storageService->storeFromBase64($validated['photo_base64'], 'personnel');
            if ($stored) {
                $validated['photo_path'] = $stored['path'];
                $validated['photo_base64'] = $stored['base64'];
            }
        } elseif (!empty($validated['photo_url']) || !empty($validated['photo_path'])) {
            foreach (['photo_url', 'photo_path'] as $field) {
                if (!empty($validated[$field]) && filter_var($validated[$field], FILTER_VALIDATE_URL)) {
                    if (!$this->storageService->isSafeUrl($validated[$field])) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            $field => ['The provided photo URL points to a restricted or private network address.'],
                        ]);
                    }
                }
            }
            $source = $validated['photo_url'] ?? $validated['photo_path'];
            $stored = $this->storageService->storeFromUrlOrPath($source, 'personnel');
            if ($stored) {
                $validated['photo_path'] = $stored['path'];
                $validated['photo_base64'] = $stored['base64'];
            } else {
                $validated['photo_path'] = str_replace('/storage/', '', parse_url($source, PHP_URL_PATH) ?? $source);
            }
        }

        unset($validated['photo'], $validated['photo_url']);

        $person = Personnel::create($validated);

        return response()->json($person, 201);
    }

    public function show(Request $request, Personnel $personnel): JsonResponse
    {
        if (! $this->canAccessPersonnel($request, $personnel)) {
            return response()->json([
                'message' => 'Unauthorized access to personnel outside your organization.',
            ], 403);
        }

        return response()->json($personnel);
    }

    public function update(UpdatePersonnelRequest $request, Personnel $personnel): JsonResponse
    {
        if (! $this->canAccessPersonnel($request, $personnel)) {
            return response()->json([
                'message' => 'Unauthorized access to personnel outside your organization.',
            ], 403);
        }

        $validated = $request->validated();

        if ($request->hasFile('photo')) {
            $stored = $this->storageService->storeUploadedImage($request->file('photo'));
            $validated['photo_path'] = $stored['path'];
            $validated['photo_base64'] = $stored['base64'];
        } elseif (!empty($validated['photo_base64']) && str_starts_with($validated['photo_base64'], 'data:image') && $validated['photo_base64'] !== $personnel->photo_base64) {
            $stored = $this->storageService->storeFromBase64($validated['photo_base64'], 'personnel');
            if ($stored) {
                $validated['photo_path'] = $stored['path'];
                $validated['photo_base64'] = $stored['base64'];
            }
        } elseif ((!empty($validated['photo_url']) || !empty($validated['photo_path'])) && ($validated['photo_url'] ?? $validated['photo_path']) !== $personnel->photo_path) {
            foreach (['photo_url', 'photo_path'] as $field) {
                if (!empty($validated[$field]) && filter_var($validated[$field], FILTER_VALIDATE_URL)) {
                    if (!$this->storageService->isSafeUrl($validated[$field])) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            $field => ['The provided photo URL points to a restricted or private network address.'],
                        ]);
                    }
                }
            }
            $source = $validated['photo_url'] ?? $validated['photo_path'];
            $stored = $this->storageService->storeFromUrlOrPath($source, 'personnel');
            if ($stored) {
                $validated['photo_path'] = $stored['path'];
                $validated['photo_base64'] = $stored['base64'];
            } else {
                $validated['photo_path'] = str_replace('/storage/', '', parse_url($source, PHP_URL_PATH) ?? $source);
            }
        }

        unset($validated['photo'], $validated['photo_url']);

        $personnel->update($validated);

        return response()->json($personnel);
    }

    public function destroy(Request $request, Personnel $personnel): JsonResponse
    {
        if (! $this->canAccessPersonnel($request, $personnel)) {
            return response()->json([
                'message' => 'Unauthorized access to personnel outside your organization.',
            ], 403);
        }

        $personnel->delete();

        return response()->json(['message' => 'Personnel removed successfully']);
    }

    public function syncNow(Request $request, Personnel $personnel): JsonResponse
    {
        if (! $this->canAccessPersonnel($request, $personnel)) {
            return response()->json([
                'message' => 'Unauthorized access to personnel outside your organization.',
            ], 403);
        }

        $targetDeviceId = $request->input('device_id');
        SyncPersonnelJob::dispatch($personnel->id, 'ADD', $targetDeviceId);

        return response()->json(['message' => 'Sync task dispatched successfully']);
    }

    public function eraseBiometrics(
        Request $request,
        Personnel $personnel,
        DataErasureService $erasureService
    ): JsonResponse {
        $personnel->loadMissing('employee');
        if ($personnel->employee && ! $this->canAccessTenantOrg($request, $personnel->employee->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to erase biometric data outside your organization.',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $result = $erasureService->erasePersonnelBiometrics(
            $personnel,
            $validated['reason'] ?? null,
            $personnel->employee?->organization_id ?? $this->resolveTenantOrganizationId($request)
        );

        return response()->json([
            'success' => true,
            'message' => 'Personnel biometric data and PII erased successfully.',
            'data' => $result,
        ]);
    }

    public function convertToEmployee(Request $request, Personnel $personnel): JsonResponse
    {
        if (! $this->canAccessPersonnel($request, $personnel)) {
            return response()->json([
                'message' => 'Unauthorized access to personnel outside your organization.',
            ], 403);
        }

        $personnel->load('employee');
        if ($personnel->employee) {
            return response()->json([
                'message' => "Personnel {$personnel->name} is already registered in the Employee Directory.",
                'employee' => $personnel->employee,
            ], 200);
        }

        $employeeCode = (string) $personnel->customize_id;

        // Ensure unique employee_code in employees table
        if (\App\Models\Employee::where('employee_code', $employeeCode)->exists()) {
            $employeeCode = 'EMP-' . $personnel->customize_id;
        }

        $nameParts = explode(' ', trim($personnel->name), 2);
        $firstName = $nameParts[0] ?: "Person {$personnel->customize_id}";
        $lastName = $nameParts[1] ?? '';

        $employeeData = [
            'personnel_id' => $personnel->id,
            'employee_code' => $employeeCode,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'employment_type' => 'full-time',
            'employment_status' => 'active',
            'phone' => $personnel->tel_num,
            'avatar' => $personnel->photo_path,
            'date_of_joining' => now()->toDateString(),
        ];

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $employeeData['organization_id'] = $tenantOrgId;
        }

        $employee = \App\Models\Employee::create($employeeData);

        return response()->json([
            'message' => "Personnel {$personnel->name} (#{$personnel->customize_id}) added to Employee Directory as Employee #{$employee->employee_code}.",
            'employee' => $employee,
        ], 201);
    }

    public function bulkSync(BulkSyncPersonnelRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->canAccessAllPersonnel($request, $validated['personnel_ids'])) {
            return response()->json([
                'message' => 'Unauthorized to sync personnel outside your organization.',
            ], 403);
        }

        $campaign = \App\Models\BulkCampaign::create([
            'user_id' => $request->user()?->id,
            'campaign_type' => 'sync_personnel',
            'total_items' => count($validated['personnel_ids']),
            'processed_items' => 0,
            'failed_items' => 0,
            'status' => 'pending',
            'payload' => [
                'personnel_ids' => $validated['personnel_ids'],
                'device_id' => $validated['device_id'] ?? null,
            ],
        ]);

        \App\Jobs\BulkPersonnelSyncJob::dispatch(
            $validated['personnel_ids'],
            $campaign->id,
            'sync',
            $validated['device_id'] ?? null
        );

        return response()->json([
            'campaign_id' => $campaign->id,
            'message' => 'Bulk personnel sync campaign queued.',
            'data' => $campaign,
        ], 202);
    }

    public function bulkDelete(BulkDeletePersonnelRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->canAccessAllPersonnel($request, $validated['personnel_ids'])) {
            return response()->json([
                'message' => 'Unauthorized to delete personnel outside your organization.',
            ], 403);
        }

        $campaign = \App\Models\BulkCampaign::create([
            'user_id' => $request->user()?->id,
            'campaign_type' => 'delete_personnel',
            'total_items' => count($validated['personnel_ids']),
            'processed_items' => 0,
            'failed_items' => 0,
            'status' => 'pending',
            'payload' => [
                'personnel_ids' => $validated['personnel_ids'],
            ],
        ]);

        \App\Jobs\BulkPersonnelSyncJob::dispatch(
            $validated['personnel_ids'],
            $campaign->id,
            'delete'
        );

        return response()->json([
            'campaign_id' => $campaign->id,
            'message' => 'Bulk personnel deletion campaign queued.',
            'data' => $campaign,
        ], 202);
    }

    protected function canAccessPersonnel(Request $request, Personnel $personnel): bool
    {
        $personnel->loadMissing('employee');
        if ($personnel->employee) {
            return $this->canAccessTenantOrg($request, $personnel->employee->organization_id);
        }

        return true;
    }

    protected function canAccessAllPersonnel(Request $request, array $personnelIds): bool
    {
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId === null) {
            return true;
        }

        return ! \App\Models\Employee::query()
            ->whereIn('personnel_id', $personnelIds)
            ->whereNotNull('organization_id')
            ->where('organization_id', '!=', $tenantOrgId)
            ->exists();
    }
}

