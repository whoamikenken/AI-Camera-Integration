<?php

namespace App\Services;

use App\Jobs\SyncPersonnelJob;
use App\Models\AccessLog;
use App\Models\Personnel;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Support\Facades\DB;

class DataErasureService
{
    protected ImageStorageService $storageService;

    public function __construct(?ImageStorageService $storageService = null)
    {
        $this->storageService = $storageService ?? app(ImageStorageService::class);
    }

    /**
     * Erase biometric templates, stored photos, and PII for a Personnel record.
     * Preserves structural/historical audit integrity while anonymizing personal data
     * and dispatching a DELETE sync command to edge cameras.
     */
    public function erasePersonnelBiometrics(
        Personnel $personnel,
        ?string $reason = null,
        ?int $organizationId = null
    ): array {
        $resolvedReason = ($reason !== null && trim($reason) !== '')
            ? trim($reason)
            : 'Biometric data erasure request';

        $personnel->loadMissing('employee');
        $orgId = $organizationId ?? $personnel->employee?->organization_id;

        $mediaPaths = [];
        if ($rawPhoto = $personnel->getRawOriginal('photo_path')) {
            $mediaPaths[] = $rawPhoto;
        }

        $accessLogMedia = AccessLog::where('customize_id', $personnel->customize_id)
            ->select(['snap_pic_url', 'scene_pic_url'])
            ->get();

        foreach ($accessLogMedia as $log) {
            if ($snap = $log->getRawOriginal('snap_pic_url')) {
                $mediaPaths[] = $snap;
            }
            if ($scene = $log->getRawOriginal('scene_pic_url')) {
                $mediaPaths[] = $scene;
            }
        }

        $hadPhoto = ! empty($personnel->getRawOriginal('photo_path')) || ! empty($personnel->getRawOriginal('photo_base64'));
        $hadConsent = $personnel->biometric_consent_at !== null;
        $customizeId = (int) $personnel->customize_id;
        $accessGroupsDetached = 0;
        $accessLogsAnonymized = 0;
        $erasedAt = now();

        DB::transaction(function () use (
            $personnel,
            $customizeId,
            $resolvedReason,
            $hadPhoto,
            $hadConsent,
            $orgId,
            $erasedAt,
            &$accessGroupsDetached,
            &$accessLogsAnonymized
        ) {
            $accessGroupsDetached = (int) $personnel->accessGroups()->detach();

            // Update quietly so erased PII is not copied into Auditable old_values
            // and PersonnelObserver does not dispatch an EDIT sync job.
            Personnel::withoutEvents(function () use ($personnel, $resolvedReason, $erasedAt) {
                $personnel->forceFill([
                    'name' => "Erased Person #{$personnel->id}",
                    'id_card' => null,
                    'tel_num' => null,
                    'address' => null,
                    'native' => null,
                    'notes' => null,
                    'mj_card_no' => null,
                    'birthday' => null,
                    'photo_path' => null,
                    'photo_base64' => null,
                    'person_type' => 1,
                    'biometric_consent_at' => null,
                    'biometric_consent_version' => null,
                    'revoked_at' => $personnel->revoked_at ?? $erasedAt,
                    'revocation_reason' => $resolvedReason,
                ])->save();
            });

            $accessLogsAnonymized = AccessLog::where('customize_id', $customizeId)->update([
                'person_name' => "Erased Person #{$personnel->id}",
                'snap_pic_url' => null,
                'scene_pic_url' => null,
            ]);

            AuditService::log(
                'erase_biometrics',
                $personnel,
                "Erased biometric data and anonymized PII for Personnel #{$personnel->id}",
                null,
                [
                    'subject_type' => 'personnel',
                    'subject_id' => $personnel->id,
                    'customize_id' => $customizeId,
                    'had_photo' => $hadPhoto,
                    'had_consent' => $hadConsent,
                    'access_groups_detached' => $accessGroupsDetached,
                    'access_logs_anonymized' => $accessLogsAnonymized,
                    'reason' => $resolvedReason,
                    'erased_at' => $erasedAt->toIso8601String(),
                ],
                $orgId
            );
        });

        $photosPurged = $this->storageService->deleteStoredMediaBatch($mediaPaths);

        SyncPersonnelJob::dispatch($personnel, 'DELETE', null, $customizeId);

        return [
            'personnel' => $personnel->fresh(['employee:id,personnel_id,employee_code,first_name,last_name,organization_id']),
            'erasure' => [
                'subject_type' => 'personnel',
                'subject_id' => $personnel->id,
                'customize_id' => $customizeId,
                'photos_purged' => $photosPurged,
                'access_groups_detached' => $accessGroupsDetached,
                'access_logs_anonymized' => $accessLogsAnonymized,
                'edge_sync_dispatched' => true,
                'reason' => $resolvedReason,
                'erased_at' => $erasedAt->toIso8601String(),
            ],
        ];
    }

    /**
     * Erase biometric templates, stored photos, and PII for a Visitor record.
     * Removes any active temporary visitor face profiles from edge cameras and
     * anonymizes linked access logs while retaining visit audit counts.
     */
    public function eraseVisitorBiometrics(
        Visitor $visitor,
        ?string $reason = null
    ): array {
        $resolvedReason = ($reason !== null && trim($reason) !== '')
            ? trim($reason)
            : 'Biometric data erasure request';

        $mediaPaths = [];
        if ($rawPhoto = $visitor->getRawOriginal('photo_path')) {
            $mediaPaths[] = $rawPhoto;
        }

        $accessLogMedia = AccessLog::where('visitor_id', $visitor->id)
            ->select(['snap_pic_url', 'scene_pic_url'])
            ->get();

        foreach ($accessLogMedia as $log) {
            if ($snap = $log->getRawOriginal('snap_pic_url')) {
                $mediaPaths[] = $snap;
            }
            if ($scene = $log->getRawOriginal('scene_pic_url')) {
                $mediaPaths[] = $scene;
            }
        }

        $visits = Visit::with('personnel')
            ->where('visitor_id', $visitor->id)
            ->get();

        /** @var array<int, array{personnel_id: int|null, customize_id: int}> $edgeDeleteTargets */
        $edgeDeleteTargets = [];

        foreach ($visits as $visit) {
            $tempPersonnel = $visit->personnel;
            if ($tempPersonnel) {
                if ($tempPhoto = $tempPersonnel->getRawOriginal('photo_path')) {
                    $mediaPaths[] = $tempPhoto;
                }
                $cId = (int) $tempPersonnel->customize_id;
                $edgeDeleteTargets[$cId] = [
                    'personnel_id' => $tempPersonnel->id,
                    'customize_id' => $cId,
                ];
            } elseif ($visit->personnel_id) {
                $cId = VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET + (int) $visit->id;
                $edgeDeleteTargets[$cId] = [
                    'personnel_id' => (int) $visit->personnel_id,
                    'customize_id' => $cId,
                ];
            }
        }

        if (is_numeric($visitor->camera_person_sn)) {
            $snCustomId = (int) $visitor->camera_person_sn;
            if (! isset($edgeDeleteTargets[$snCustomId])) {
                $edgeDeleteTargets[$snCustomId] = [
                    'personnel_id' => null,
                    'customize_id' => $snCustomId,
                ];
            }
        }

        $hadPhoto = ! empty($visitor->getRawOriginal('photo_path')) || ! empty($visitor->getRawOriginal('photo_base64'));
        $hadConsent = $visitor->biometric_consent_at !== null;
        $accessLogsAnonymized = 0;
        $erasedAt = now();

        DB::transaction(function () use (
            $visitor,
            $visits,
            $resolvedReason,
            $hadPhoto,
            $hadConsent,
            $erasedAt,
            &$accessLogsAnonymized
        ) {
            foreach ($visits as $visit) {
                if ($visit->personnel) {
                    $tempPersonnel = $visit->personnel;
                    Personnel::withoutEvents(function () use ($tempPersonnel) {
                        $tempPersonnel->delete();
                    });
                }

                if ($visit->personnel_id !== null || $visit->sync_status !== Visit::SYNC_REVOKED) {
                    $visit->update([
                        'personnel_id' => null,
                        'sync_status' => Visit::SYNC_REVOKED,
                        'sync_error' => null,
                        'revoked_at' => $visit->revoked_at ?? $erasedAt,
                    ]);
                }
            }

            Visitor::withoutEvents(function () use ($visitor) {
                $visitor->forceFill([
                    'first_name' => 'Erased',
                    'last_name' => "Visitor #{$visitor->id}",
                    'email' => null,
                    'phone' => null,
                    'company' => null,
                    'id_type' => null,
                    'id_number' => null,
                    'notes' => null,
                    'photo_path' => null,
                    'photo_base64' => null,
                    'camera_person_sn' => null,
                    'source_stranger_snap_id' => null,
                    'biometric_consent_at' => null,
                    'biometric_consent_version' => null,
                ])->save();
            });

            $accessLogsAnonymized = AccessLog::where('visitor_id', $visitor->id)->update([
                'person_name' => "Erased Visitor #{$visitor->id}",
                'snap_pic_url' => null,
                'scene_pic_url' => null,
            ]);

            AuditService::log(
                'erase_biometrics',
                $visitor,
                "Erased biometric data and anonymized PII for Visitor #{$visitor->id}",
                null,
                [
                    'subject_type' => 'visitor',
                    'subject_id' => $visitor->id,
                    'had_photo' => $hadPhoto,
                    'had_consent' => $hadConsent,
                    'access_logs_anonymized' => $accessLogsAnonymized,
                    'reason' => $resolvedReason,
                    'erased_at' => $erasedAt->toIso8601String(),
                ],
                $visitor->organization_id
            );
        });

        $photosPurged = $this->storageService->deleteStoredMediaBatch($mediaPaths);

        foreach ($edgeDeleteTargets as $target) {
            SyncPersonnelJob::dispatch($target['personnel_id'], 'DELETE', null, $target['customize_id']);
        }

        VisitorSyncService::invalidateStatsCache();

        return [
            'visitor' => $visitor->fresh(),
            'erasure' => [
                'subject_type' => 'visitor',
                'subject_id' => $visitor->id,
                'photos_purged' => $photosPurged,
                'access_logs_anonymized' => $accessLogsAnonymized,
                'edge_sync_dispatched' => count($edgeDeleteTargets) > 0,
                'edge_delete_count' => count($edgeDeleteTargets),
                'reason' => $resolvedReason,
                'erased_at' => $erasedAt->toIso8601String(),
            ],
        ];
    }
}
