<?php

namespace App\Jobs;

use App\Models\Employee;
use App\Services\EmployeeOffboardingService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessScheduledOffboardingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public ?string $asOfDate = null
    ) {}

    public function handle(?EmployeeOffboardingService $offboardingService = null): void
    {
        $offboardingService = $offboardingService ?? app(EmployeeOffboardingService::class);
        $targetDate = $this->asOfDate
            ? Carbon::parse($this->asOfDate)->toDateString()
            : Carbon::today()->toDateString();

        $dueEmployees = Employee::with(['user', 'personnel'])
            ->whereNotNull('date_of_leaving')
            ->whereDate('date_of_leaving', '<=', $targetDate)
            ->where(function ($query) {
                $query->whereNotIn('employment_status', ['terminated', 'resigned'])
                    ->orWhereHas('personnel', fn ($q) => $q->whereNull('revoked_at'))
                    ->orWhereHas('user', fn ($q) => $q->where('is_active', true));
            })
            ->get();

        if ($dueEmployees->isEmpty()) {
            return;
        }

        $processed = 0;
        foreach ($dueEmployees as $employee) {
            try {
                $status = $employee->employment_status === 'resigned' ? 'resigned' : 'terminated';
                $offboardingService->offboard(
                    employee: $employee,
                    status: $status,
                    reason: 'Scheduled offboarding on date of leaving',
                    dateOfLeaving: $employee->date_of_leaving?->toDateString() ?? $targetDate
                );
                $processed++;
            } catch (\Throwable $e) {
                Log::error("ProcessScheduledOffboardingsJob: Failed to offboard employee #{$employee->id}: {$e->getMessage()}", [
                    'employee_id' => $employee->id,
                    'exception' => $e,
                ]);
            }
        }

        Log::info("ProcessScheduledOffboardingsJob: Offboarded {$processed} employee(s) reaching date_of_leaving <= {$targetDate}.");
    }
}
