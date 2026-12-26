<?php

namespace App\Services;

use App\Events\VisitorCheckedIn;
use App\Events\VisitorCheckedOut;
use App\Events\VisitorSyncUpdated;
use App\Jobs\SyncPersonnelJob;
use App\Models\Device;
use App\Models\Personnel;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\Visit;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VisitorSyncService
{
    public const VISITOR_CUSTOM_ID_OFFSET = 900000;

    protected ImageStorageService $storageService;

    public function __construct(?ImageStorageService $storageService = null)
    {
        $this->storageService = $storageService ?? app(ImageStorageService::class);
    }

    /**
     * Attach or update a biometric face image on a Visitor profile from
     * an uploaded file, webcam Base64 data URI, URL/path, or StrangerSnap ID.
     */
    public function attachFace(
        Visitor $visitor,
        ?UploadedFile $photoFile = null,
        ?string $photoBase64 = null,
        ?string $photoUrl = null,
        ?int $sourceStrangerSnapId = null
    ): Visitor {
        $updates = [];

        if ($sourceStrangerSnapId) {
            $snap = StrangerSnap::find($sourceStrangerSnapId);
            if ($snap) {
                $updates['source_stranger_snap_id'] = $snap->id;
                if (!$photoFile && empty($photoBase64) && empty($photoUrl)) {
                    $photoUrl = $snap->getRawOriginal('snap_pic_url') ?: $snap->snap_pic_url;
                }
            }
        }

        if ($photoFile) {
            $stored = $this->storageService->storeUploadedImage($photoFile, 'visitors');
            $updates['photo_path'] = $stored['path'];
            $updates['photo_base64'] = $stored['base64'];
        } elseif (!empty($photoBase64) && str_starts_with($photoBase64, 'data:image')) {
            $stored = $this->storageService->storeFromBase64($photoBase64, 'visitors');
            if ($stored) {
                $updates['photo_path'] = $stored['path'];
                $updates['photo_base64'] = $stored['base64'];
            }
        } elseif (!empty($photoUrl)) {
            if (filter_var($photoUrl, FILTER_VALIDATE_URL) && !str_contains($photoUrl, '/api/media/') && !str_contains($photoUrl, '/storage/')) {
                if (!$this->storageService->isSafeUrl($photoUrl)) {
                    throw ValidationException::withMessages([
                        'photo_url' => ['The provided photo URL points to a restricted or private network address.'],
                    ]);
                }
            }
            $stored = $this->storageService->storeFromUrlOrPath($photoUrl, 'visitors');
            if ($stored) {
                $updates['photo_path'] = $stored['path'];
                $updates['photo_base64'] = $stored['base64'];
            } else {
                $updates['photo_path'] = ltrim(
                    preg_replace('#^.*?/api/media/#', '', preg_replace('#^.*?/storage/#', '', parse_url($photoUrl, PHP_URL_PATH) ?? $photoUrl)),
                    '/'
                );
            }
        }

        if (!empty($updates)) {
            $visitor->update($updates);
        }

        return $visitor->fresh();
    }

    public static function invalidateStatsCache(): void
    {
        try {
            $ver = (int) Cache::get('visitor_stats:version', 1);
            Cache::put('visitor_stats:version', $ver + 1, 86400);
            Cache::forget('visitor_stats:all');
        } catch (\Throwable) {
            // Ignore cache failures
        }
    }

    /**
     * Resolve or re-encode Base64 image data for a visitor so MQTT EditPerson always receives pic data.
     */
    protected function resolveVisitorPhotoBase64(?Visitor $visitor): ?string
    {
        if (!$visitor) {
            return null;
        }

        if (!empty($visitor->photo_base64)) {
            return $visitor->photo_base64;
        }

        if (!empty($visitor->photo_path)) {
            $stored = $this->storageService->storeFromUrlOrPath($visitor->photo_path, 'visitors');
            if ($stored && !empty($stored['base64'])) {
                $visitor->update([
                    'photo_path' => $stored['path'],
                    'photo_base64' => $stored['base64'],
                ]);
                return $stored['base64'];
            }

            $media = $this->storageService->getMedia($visitor->photo_path);
            if ($media && !empty($media['content'])) {
                $mime = $media['mime_type'] ?? $media['mime'] ?? 'image/jpeg';
                $b64 = 'data:' . $mime . ';base64,' . base64_encode($media['content']);
                $visitor->update(['photo_base64' => $b64]);
                return $b64;
            }
        }

        return null;
    }

    /**
     * Compute deterministic temporary camera customId for a visit.
     */
    public function cameraCustomIdForVisit(Visit $visit): int
    {
        return self::VISITOR_CUSTOM_ID_OFFSET + (int) $visit->id;
    }

    /**
     * Provision temporary face biometric profile to camera network via Sync Outbox Queue.
     */
    public function provisionVisitorFace(Visit $visit): ?Personnel
    {
        $visitor = $visit->visitor;
        if ($visitor && $visitor->is_blocked) {
            throw new HttpException(403, 'Visitor is on the security watchlist and cannot be provisioned.');
        }

        $photoBase64 = $this->resolveVisitorPhotoBase64($visitor);
        $validEnd = $visit->expires_at ?? $visit->expected_departure ?? now()->endOfDay();

        return DB::transaction(function () use ($visit, $visitor, $photoBase64, $validEnd) {
            $customizeId = $this->cameraCustomIdForVisit($visit);

            $personnelAttributes = [
                'name' => $visitor ? $visitor->name : "Visitor #{$visit->id}",
                'person_type' => 0, // Temporary Whitelist
                'temp_valid' => 1,
                'valid_begin' => $visit->check_in_time ?? now(),
                'valid_end' => $validEnd,
                'effect_number' => 10000,
                'photo_path' => $visitor?->photo_path,
                'photo_base64' => $photoBase64,
                'tel_num' => $visitor?->phone,
                'id_card' => $visitor?->id_number,
                'notes' => "Visitor Visit #{$visit->id}" . ($visitor?->company ? " ({$visitor->company})" : ''),
            ];

            // Use withoutEvents so PersonnelObserver does not double-dispatch SyncPersonnelJob
            $personnel = Personnel::withoutEvents(function () use ($customizeId, $personnelAttributes) {
                $existing = Personnel::where('customize_id', $customizeId)->first();
                if ($existing) {
                    $existing->update($personnelAttributes);
                    return $existing->fresh();
                }

                return Personnel::create(array_merge([
                    'customize_id' => $customizeId,
                    'person_uuid' => (string) Str::uuid(),
                ], $personnelAttributes));
            });

            $visit->update([
                'personnel_id' => $personnel->id,
                'sync_status' => Visit::SYNC_PENDING,
                'sync_error' => null,
            ]);

            if ($visitor) {
                $visitor->update(['camera_person_sn' => (string) $customizeId]);
            }

            // Single dispatch to Sync Outbox Queue (camera-sync)
            SyncPersonnelJob::dispatch($personnel, 'ADD');

            return $personnel;
        });
    }

    /**
     * Revoke and delete temporary face profile from camera network on checkout, cancellation, or expiry.
     * Retains the visitors profile, face image, visits history, and access_logs.
     */
    public function revokeVisitorFace(Visit $visit): void
    {
        $customizeId = $this->cameraCustomIdForVisit($visit);
        $personnel = $visit->personnel_id
            ? Personnel::find($visit->personnel_id)
            : Personnel::where('customize_id', $customizeId)->first();

        $effectiveCustomId = (int) ($personnel?->customize_id ?? $customizeId);
        $personnelId = $personnel?->id ?? $visit->personnel_id;

        // Dispatch a single DELETE job via the Sync Outbox Queue
        SyncPersonnelJob::dispatch($personnelId, 'DELETE', null, $effectiveCustomId);

        if ($personnel) {
            Personnel::withoutEvents(function () use ($personnel) {
                $personnel->delete();
            });
        }

        $hasActiveDevices = Device::where('is_active', true)->exists();
        $visit->update([
            'personnel_id' => null,
            'sync_status' => $hasActiveDevices ? Visit::SYNC_PENDING : Visit::SYNC_REVOKED,
            'sync_error' => null,
            'revoked_at' => $hasActiveDevices ? $visit->revoked_at : now(),
        ]);
    }

    /**
     * Retry a failed or pending camera enrollment/revocation sync for a visit.
     */
    public function retrySync(Visit $visit): Visit
    {
        $visit->loadMissing('visitor', 'personnel');

        if (in_array($visit->status, ['checked_in', 'overstayed'], true)) {
            $this->provisionVisitorFace($visit);
        } elseif (in_array($visit->status, ['checked_out', 'cancelled'], true)) {
            $this->revokeVisitorFace($visit);
        } else {
            throw ValidationException::withMessages([
                'status' => ["Cannot retry camera sync for visit with status '{$visit->status}'."],
            ]);
        }

        $fresh = $visit->fresh(['visitor', 'host', 'personnel', 'latestAccessLog.device']);
        $this->broadcastSyncUpdated($fresh);

        return $fresh;
    }

    /**
     * Express Desk check-in: reuse an existing visitor or create a new visitor with face image,
     * create the visit record, check in, and dispatch temporary camera whitelist sync.
     */
    public function expressCheckIn(array $data, ?UploadedFile $photoFile = null): Visit
    {
        $visitor = null;

        if (!empty($data['visitor_id'])) {
            $visitor = Visitor::findOrFail((int) $data['visitor_id']);
            if ($visitor->is_blocked) {
                throw new HttpException(403, 'Visitor is on the security watchlist and denied entry.');
            }
            // Optionally refresh contact info or face image if newly provided
            $profileUpdates = array_filter([
                'company' => $data['company'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
            if (!empty($profileUpdates)) {
                $visitor->update($profileUpdates);
            }
        } else {
            [$firstName, $lastName] = $this->splitName(
                $data['full_name'] ?? null,
                $data['first_name'] ?? null,
                $data['last_name'] ?? null
            );

            $visitor = Visitor::create([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'company' => $data['company'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'id_type' => $data['id_type'] ?? null,
                'id_number' => $data['id_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'source_stranger_snap_id' => !empty($data['source_stranger_snap_id']) ? (int) $data['source_stranger_snap_id'] : null,
                'is_blocked' => false,
            ]);
        }

        if ($photoFile || !empty($data['photo_base64']) || !empty($data['photo_url']) || !empty($data['source_stranger_snap_id'])) {
            $visitor = $this->attachFace(
                $visitor,
                $photoFile,
                $data['photo_base64'] ?? null,
                $data['photo_url'] ?? null,
                !empty($data['source_stranger_snap_id']) ? (int) $data['source_stranger_snap_id'] : null
            );
        }

        $expiresAt = !empty($data['expires_at'])
            ? Carbon::parse($data['expires_at'])
            : (!empty($data['expected_departure']) ? Carbon::parse($data['expected_departure']) : now()->endOfDay());

        $ndaSigned = isset($data['nda_signed'])
            ? (filter_var($data['nda_signed'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false)
            : true;

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => !empty($data['host_employee_id']) ? (int) $data['host_employee_id'] : null,
            'purpose' => $data['purpose'] ?? 'meeting',
            'purpose_detail' => $data['purpose_detail'] ?? null,
            'expected_arrival' => now(),
            'expected_departure' => $expiresAt,
            'expires_at' => $expiresAt,
            'badge_number' => $data['badge_number'] ?? null,
            'nda_signed' => $ndaSigned,
            'status' => 'expected',
            'sync_status' => Visit::SYNC_PENDING,
        ]);

        $checkedIn = $this->checkIn($visit, [
            'badge_number' => $visit->badge_number,
            'nda_signed' => $ndaSigned,
            'expires_at' => $expiresAt,
        ]);

        $vName = trim(($visitor->first_name ?? '') . ' ' . ($visitor->last_name ?? '')) ?: "Visitor #{$checkedIn->id}";
        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'security', 'receptionist'],
            'Visitor Express Check-In',
            "{$vName} completed express check-in and biometric provisioning.",
            'info',
            'visitor',
            '#visitors',
            ['visit_id' => $checkedIn->id, 'visitor_id' => $checkedIn->visitor_id]
        );

        return $checkedIn;
    }

    /**
     * Cancel an expected or checked-in visit and revoke edge camera access.
     */
    public function cancelVisit(Visit $visit, ?\App\Models\User $user = null, ?string $reason = null): Visit
    {
        if (in_array($visit->status, ['cancelled', 'checked_out', 'no_show'])) {
            throw ValidationException::withMessages([
                'status' => ["Cannot cancel visit with status '{$visit->status}'."],
            ]);
        }

        // Immediately de-provision camera face whitelist
        $this->revokeVisitorFace($visit);

        $cancellationReason = !empty(trim((string) ($reason ?? ''))) ? trim((string) ($reason ?? '')) : 'Cancelled by user';
        $visit->update([
            'status' => 'cancelled',
            'cancellation_reason' => $cancellationReason,
            'cancelled_by' => $user?->id,
            'cancelled_at' => now(),
        ]);

        $freshVisit = $visit->fresh(['visitor', 'host', 'personnel']);
        self::invalidateStatsCache();

        try {
            VisitorCheckedOut::dispatch($freshVisit);
        } catch (\Throwable $e) {
            Log::warning("Failed to broadcast visitor cancellation: " . $e->getMessage());
        }

        return $freshVisit;
    }

    /**
     * Check in an expected or walk-in visitor.
     */
    public function checkIn(Visit $visit, array $data = []): Visit
    {
        if ($visit->status === 'checked_in') {
            throw ValidationException::withMessages([
                'status' => ['Visit is already checked in.'],
            ]);
        }

        $visitor = $visit->visitor;
        if ($visitor && $visitor->is_blocked) {
            throw new HttpException(403, 'Visitor is on the security watchlist and denied entry.');
        }

        $expiresAt = !empty($data['expires_at'])
            ? Carbon::parse($data['expires_at'])
            : ($visit->expires_at ?? $visit->expected_departure ?? now()->endOfDay());

        $checkInTime = !empty($data['check_in_time'])
            ? ($data['check_in_time'] instanceof \DateTimeInterface ? Carbon::instance($data['check_in_time']) : Carbon::parse($data['check_in_time']))
            : now();

        $ndaSigned = isset($data['nda_signed'])
            ? (filter_var($data['nda_signed'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false)
            : (bool) ($visit->nda_signed ?? false);

        $visit->update([
            'status' => 'checked_in',
            'check_in_time' => $checkInTime,
            'expires_at' => $expiresAt,
            'expected_departure' => $visit->expected_departure ?? $expiresAt,
            'badge_number' => $data['badge_number'] ?? $visit->badge_number,
            'nda_signed' => $ndaSigned,
            'sync_status' => Visit::SYNC_PENDING,
            'sync_error' => null,
        ]);

        $this->provisionVisitorFace($visit);

        $freshVisit = $visit->fresh(['visitor', 'host', 'personnel', 'latestAccessLog.device']);
        self::invalidateStatsCache();

        try {
            VisitorCheckedIn::dispatch($freshVisit);
        } catch (\Throwable $e) {
            Log::warning("Failed to broadcast VisitorCheckedIn: " . $e->getMessage());
        }

        if ($freshVisit->host?->user_id) {
            $vName = trim(($freshVisit->visitor?->first_name ?? '') . ' ' . ($freshVisit->visitor?->last_name ?? '')) ?: "Visitor #{$freshVisit->id}";
            NotificationService::notifyUser(
                (int) $freshVisit->host->user_id,
                'Your Visitor Has Arrived',
                "{$vName} has checked in" . ($freshVisit->badge_number ? " (Badge {$freshVisit->badge_number})" : '') . '.',
                'info',
                'visitor',
                '#visitors',
                ['visit_id' => $freshVisit->id, 'visitor_id' => $freshVisit->visitor_id]
            );
        }

        return $freshVisit;
    }

    /**
     * Check out a visitor and revoke camera whitelist access.
     */
    public function checkOut(Visit $visit): Visit
    {
        if ($visit->status === 'checked_out') {
            throw ValidationException::withMessages([
                'status' => ['Visit is already checked out.'],
            ]);
        }

        $visit->update([
            'status' => 'checked_out',
            'check_out_time' => now(),
        ]);

        $this->revokeVisitorFace($visit);

        $freshVisit = $visit->fresh(['visitor', 'host', 'latestAccessLog.device']);
        self::invalidateStatsCache();

        try {
            VisitorCheckedOut::dispatch($freshVisit);
        } catch (\Throwable $e) {
            Log::warning("Failed to broadcast VisitorCheckedOut: " . $e->getMessage());
        }

        return $freshVisit;
    }

    /**
     * Called by SyncDevicePersonnelJob / SyncPersonnelJob when a camera sync completes or fails.
     * Keeps visits.sync_status, visits.sync_error, and visitors.camera_person_sn in sync with edge hardware.
     */
    public function handleSyncTaskOutcome(
        ?SyncTask $task,
        string $action,
        bool $success,
        ?string $errorMessage = null,
        ?array $responseData = null,
        ?int $customizeId = null
    ): void {
        $visit = null;

        if ($task?->personnel_id) {
            $visit = Visit::where('personnel_id', $task->personnel_id)->latest('id')->first();
        }

        if (!$visit && $customizeId && $customizeId >= self::VISITOR_CUSTOM_ID_OFFSET) {
            $derivedVisitId = $customizeId - self::VISITOR_CUSTOM_ID_OFFSET;
            $visit = Visit::find($derivedVisitId);
        }

        if (!$visit) {
            return;
        }

        $actionUpper = strtoupper($action);
        $effectiveCustomId = $customizeId
            ?? (is_array($task?->payload) ? ($task->payload['customize_id'] ?? null) : null)
            ?? $this->cameraCustomIdForVisit($visit);

        if ($actionUpper === 'DELETE') {
            $tasksQuery = SyncTask::where('action', 'DELETE')
                ->when($visit->created_at, fn ($q) => $q->where('created_at', '>=', $visit->created_at->copy()->subMinute()))
                ->orderByDesc('id');

            $applyCustomIdFilter = function ($q) use ($effectiveCustomId) {
                if (DB::getDriverName() === 'pgsql') {
                    $q->whereRaw("(payload->>'customize_id') = ?", [(string) $effectiveCustomId]);
                } else {
                    $q->where('payload->customize_id', (int) $effectiveCustomId)
                        ->orWhere('payload->customize_id', (string) $effectiveCustomId);
                }
            };

            if ($task?->personnel_id && $effectiveCustomId) {
                $tasksQuery->where(function ($outer) use ($task, $applyCustomIdFilter) {
                    $outer->where('personnel_id', $task->personnel_id)
                        ->orWhere($applyCustomIdFilter);
                });
                $tasks = $tasksQuery->get()->unique('device_id');
            } elseif ($task?->personnel_id) {
                $tasks = $tasksQuery->where('personnel_id', $task->personnel_id)->get()->unique('device_id');
            } elseif ($effectiveCustomId) {
                $tasksQuery->where($applyCustomIdFilter);
                $tasks = $tasksQuery->get()->unique('device_id');
            } else {
                $tasks = collect();
            }

            if ($tasks->isNotEmpty()) {
                $statuses = $tasks->map(function ($t) use ($task, $success) {
                    if ($task && $t->id === $task->id) {
                        return $success ? 'COMPLETED' : 'FAILED';
                    }
                    return strtoupper((string) $t->status);
                });
                $pending = $statuses->filter(fn ($s) => in_array($s, ['PENDING', 'PROCESSING'], true))->count();
                $failed = $statuses->filter(fn ($s) => $s === 'FAILED')->count();
                $completed = $statuses->filter(fn ($s) => $s === 'COMPLETED')->count();

                if ($pending > 0 && $failed === 0) {
                    $visit->update(['sync_status' => Visit::SYNC_PENDING, 'sync_error' => null]);
                } elseif ($failed > 0 && $completed > 0) {
                    $visit->update(['sync_status' => Visit::SYNC_PARTIAL, 'sync_error' => $errorMessage ?: "{$failed} camera(s) failed revocation"]);
                } elseif ($failed > 0) {
                    $visit->update(['sync_status' => Visit::SYNC_FAILED, 'sync_error' => $errorMessage ?: 'Camera revocation failed']);
                } else {
                    $visit->update(['sync_status' => Visit::SYNC_REVOKED, 'sync_error' => null, 'revoked_at' => now()]);
                }
            } elseif ($success) {
                $visit->update([
                    'sync_status' => Visit::SYNC_REVOKED,
                    'sync_error' => null,
                    'revoked_at' => now(),
                ]);
            } else {
                $visit->update([
                    'sync_status' => Visit::SYNC_FAILED,
                    'sync_error' => $errorMessage ?: 'Camera sync failed',
                ]);
            }
        } else {
            if ($success) {
                $returnedSn = $responseData['info']['customId']
                    ?? $responseData['info']['personId']
                    ?? ($customizeId ? (string) $customizeId : null);

                if ($visit->visitor && $returnedSn) {
                    $visit->visitor->update(['camera_person_sn' => (string) $returnedSn]);
                }
            }

            $tasks = $visit->personnel_id
                ? SyncTask::where('personnel_id', $visit->personnel_id)
                    ->whereIn('action', ['ADD', 'EDIT'])
                    ->orderByDesc('id')
                    ->get()
                    ->unique('device_id')
                : collect();

            if ($tasks->isNotEmpty()) {
                $statuses = $tasks->map(function ($t) use ($task, $success) {
                    if ($task && $t->id === $task->id) {
                        return $success ? 'COMPLETED' : 'FAILED';
                    }
                    return strtoupper((string) $t->status);
                });
                $pending = $statuses->filter(fn ($s) => in_array($s, ['PENDING', 'PROCESSING'], true))->count();
                $failed = $statuses->filter(fn ($s) => $s === 'FAILED')->count();
                $completed = $statuses->filter(fn ($s) => $s === 'COMPLETED')->count();

                if ($pending > 0 && $failed === 0) {
                    $visit->update([
                        'sync_status' => Visit::SYNC_PENDING,
                        'sync_error' => null,
                    ]);
                } elseif ($failed > 0 && $completed > 0) {
                    $visit->update([
                        'sync_status' => Visit::SYNC_PARTIAL,
                        'sync_error' => $errorMessage ?: "{$failed} camera(s) failed to sync",
                    ]);
                } elseif ($failed > 0) {
                    $visit->update([
                        'sync_status' => Visit::SYNC_FAILED,
                        'sync_error' => $errorMessage ?: 'Camera sync failed',
                    ]);
                } else {
                    $visit->update([
                        'sync_status' => Visit::SYNC_SYNCED,
                        'sync_error' => null,
                        'synced_at' => now(),
                    ]);
                }
            } elseif ($success) {
                $visit->update([
                    'sync_status' => Visit::SYNC_SYNCED,
                    'sync_error' => null,
                    'synced_at' => now(),
                ]);
            } else {
                $visit->update([
                    'sync_status' => Visit::SYNC_FAILED,
                    'sync_error' => $errorMessage ?: 'Camera sync failed',
                ]);
            }
        }

        self::invalidateStatsCache();
        $this->broadcastSyncUpdated($visit->fresh(['visitor']));
    }

    protected function broadcastSyncUpdated(Visit $visit): void
    {
        try {
            VisitorSyncUpdated::dispatch($visit);
        } catch (\Throwable $e) {
            Log::warning("Failed to broadcast VisitorSyncUpdated for visit #{$visit->id}: " . $e->getMessage());
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(?string $fullName, ?string $firstName, ?string $lastName): array
    {
        if (!empty(trim((string) $firstName))) {
            return [trim((string) $firstName), trim((string) ($lastName ?? ''))];
        }

        $parts = preg_split('/\s+/', trim((string) ($fullName ?? '')), 2);
        return [$parts[0] ?: 'Visitor', $parts[1] ?? ''];
    }
}
