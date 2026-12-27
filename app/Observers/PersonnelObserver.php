<?php

namespace App\Observers;

use App\Events\PersonnelUpdated;
use App\Jobs\SyncPersonnelJob;
use App\Models\Personnel;
use Illuminate\Support\Facades\Cache;

class PersonnelObserver
{
    public function created(Personnel $personnel): void
    {
        if ($personnel->customize_id) {
            Cache::forget("emp_custom_id:{$personnel->customize_id}");
        }

        SyncPersonnelJob::dispatch($personnel->id, 'ADD');
        broadcast(new PersonnelUpdated(
            action: 'created',
            personType: (int) $personnel->person_type,
            oldPersonType: null,
            personnelId: $personnel->id,
            name: $personnel->name
        ));
    }

    public function updated(Personnel $personnel): void
    {
        if ($personnel->customize_id) {
            Cache::forget("emp_custom_id:{$personnel->customize_id}");
        }
        if ($personnel->isDirty('customize_id')) {
            $oldCustomizeId = $personnel->getOriginal('customize_id');
            if ($oldCustomizeId) {
                Cache::forget("emp_custom_id:{$oldCustomizeId}");
            }
        }

        // Skip dispatching EDIT sync when personnel is revoked or transitioning revocation state;
        // offboarding/rehire workflows explicitly dispatch DELETE / ADD after transaction commit.
        if ($personnel->revoked_at === null && ! $personnel->wasChanged('revoked_at')) {
            SyncPersonnelJob::dispatch($personnel->id, 'EDIT');
        }
        broadcast(new PersonnelUpdated(
            action: 'updated',
            personType: (int) $personnel->person_type,
            oldPersonType: $personnel->isDirty('person_type') ? (int) $personnel->getOriginal('person_type') : null,
            personnelId: $personnel->id,
            name: $personnel->name
        ));
    }

    public function deleting(Personnel $personnel): void
    {
        if ($personnel->customize_id) {
            Cache::forget("emp_custom_id:{$personnel->customize_id}");
        }

        // Telemetry access logs are preserved as immutable compliance audit records

        // Preserve person_name & customize_id snapshot on prior SyncTask rows before personnel_id becomes NULL
        $snapshot = [
            'person_name' => $personnel->name,
            'customize_id' => $personnel->customize_id,
        ];
        \App\Models\SyncTask::where('personnel_id', $personnel->id)
            ->get()
            ->each(function (\App\Models\SyncTask $task) use ($snapshot) {
                $existingPayload = is_array($task->payload) ? $task->payload : [];
                $task->update([
                    'payload' => array_merge($existingPayload, $snapshot),
                ]);
            });

        SyncPersonnelJob::dispatch($personnel->id, 'DELETE', null, $personnel->customize_id, null, $personnel->name);
        broadcast(new PersonnelUpdated(
            action: 'deleted',
            personType: (int) $personnel->person_type,
            oldPersonType: null,
            personnelId: $personnel->id,
            name: $personnel->name
        ));
    }
}
