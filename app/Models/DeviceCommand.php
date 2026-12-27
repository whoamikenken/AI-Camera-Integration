<?php

namespace App\Models;

use App\Services\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DeviceCommand extends Model
{
    use HasFactory, MassPrunable;

    /**
     * Atomically allocate the next monotonically increasing WAN reverse-poll task_id.
     */
    public static function nextTaskId(): int
    {
        if (DB::getDriverName() === 'pgsql') {
            return (int) DB::scalar("SELECT nextval('device_commands_task_id_seq')");
        }

        // Safe fallback for SQLite / non-PostgreSQL drivers
        return ((int) static::max('task_id')) + 1;
    }

    protected $table = 'device_commands';

    protected $fillable = [
        'device_id',
        'message_id',
        'task_id',
        'operator',
        'transport',
        'status',
        'payload',
        'response',
        'result_payload',
        'error_message',
        'progress_text',
        'dispatched_at',
        'completed_at',
    ];

    protected $casts = [
        'device_id' => 'integer',
        'task_id' => 'integer',
        'payload' => 'array',
        'response' => 'array',
        'result_payload' => 'array',
        'dispatched_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * Get the prunable model query using configured retention policy.
     */
    public function prunable(): Builder
    {
        $days = (int) SettingService::get('retention.device_commands_days', 30);
        if ($days <= 0) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('created_at', '<=', now()->subDays($days));
    }

    public function markExecuting(?string $progressText = null): self
    {
        $updates = ['status' => 'executing'];
        if ($progressText !== null) {
            $updates['progress_text'] = $progressText;
        }
        $this->update($updates);

        return $this;
    }

    public function markCompleted(array $response, ?array $resultPayload = null, ?string $progressText = null): self
    {
        $updates = [
            'status' => 'completed',
            'response' => $response,
            'completed_at' => now(),
        ];

        if ($resultPayload !== null) {
            $updates['result_payload'] = $resultPayload;
        }
        if ($progressText !== null) {
            $updates['progress_text'] = $progressText;
        }

        $this->update($updates);

        return $this;
    }

    public function markFailed(array|string $response, ?string $errorMessage = null, ?array $resultPayload = null, ?string $progressText = null): self
    {
        $resp = is_array($response) ? $response : null;
        $err = $errorMessage ?: (is_string($response) ? $response : ($response['desc'] ?? $response['error'] ?? 'Command execution failed'));

        $updates = [
            'status' => 'failed',
            'response' => $resp,
            'error_message' => $err,
            'completed_at' => now(),
        ];

        if ($resultPayload !== null) {
            $updates['result_payload'] = $resultPayload;
        }
        if ($progressText !== null) {
            $updates['progress_text'] = $progressText;
        }

        $this->update($updates);

        $deviceLabel = $this->device?->name ?? "Device #{$this->device_id}";
        \App\Services\NotificationService::notifyRolesThrottled(
            "cmd_fail:{$this->device_id}:{$this->operator}",
            300,
            ['super-admin', 'admin'],
            "Command Failed: {$this->operator}",
            "{$deviceLabel}: {$err}",
            'warning',
            'device',
            '#devices',
            ['device_command_id' => $this->id, 'device_id' => $this->device_id, 'operator' => $this->operator]
        );

        return $this;
    }
}
