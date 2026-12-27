<?php

namespace App\Http\Controllers;

use App\Jobs\SyncPersonnelJob;
use App\Models\SyncTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SyncTask::with(['device', 'personnel:id,customize_id,name,person_type,photo_path']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->input('device_id'));
        }

        if ($request->filled('personnel_id')) {
            $query->where('personnel_id', (int) $request->input('personnel_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', strtoupper((string) $request->input('action')));
        }

        $perPage = $request->filled('per_page') ? (int) $request->input('per_page') : 20;
        $tasks = $query->orderBy('id', 'desc')->paginate($perPage);

        return response()->json($tasks);
    }

    public function retry(SyncTask $syncTask): JsonResponse
    {
        $syncTask->update([
            'status' => 'PENDING',
            'attempts' => $syncTask->attempts + 1,
            'error_message' => null,
        ]);

        $this->dispatchRetryJob($syncTask);

        return response()->json(['message' => 'Task queued for retry']);
    }

    public function retryFailed(Request $request): JsonResponse
    {
        $query = SyncTask::with(['device', 'personnel:id,customize_id,name'])
            ->where('status', 'FAILED');

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->input('device_id'));
        }

        if ($request->filled('personnel_id')) {
            $query->where('personnel_id', (int) $request->input('personnel_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', strtoupper((string) $request->input('action')));
        }

        $retriedCount = 0;

        $query->chunkById(100, function ($tasks) use (&$retriedCount) {
            foreach ($tasks as $syncTask) {
                $claimed = DB::transaction(function () use ($syncTask): bool {
                    $locked = SyncTask::whereKey($syncTask->id)
                        ->where('status', 'FAILED')
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return false;
                    }

                    $locked->update([
                        'status' => 'PENDING',
                        'attempts' => $locked->attempts + 1,
                        'error_message' => null,
                    ]);

                    return true;
                });

                if (! $claimed) {
                    continue;
                }

                $this->dispatchRetryJob($syncTask);
                $retriedCount++;
            }
        });

        $message = $retriedCount === 0
            ? 'No failed sync tasks to retry.'
            : ($retriedCount === 1
                ? '1 failed sync task queued for retry.'
                : "{$retriedCount} failed sync tasks queued for retry.");

        return response()->json([
            'success' => true,
            'retried_count' => $retriedCount,
            'message' => $message,
        ]);
    }

    private function dispatchRetryJob(SyncTask $syncTask): void
    {
        $device = $syncTask->device;
        $targetDeviceId = $device ? $device->id : null;

        $customizeId = $syncTask->personnel?->customize_id
            ?? ($syncTask->payload['customize_id'] ?? null);

        SyncPersonnelJob::dispatch(
            $syncTask->personnel_id,
            $syncTask->action,
            $targetDeviceId,
            $customizeId,
            $syncTask->id,
            $syncTask->personnel?->name ?? ($syncTask->payload['person_name'] ?? null)
        );
    }
}
