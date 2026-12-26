<?php

namespace App\Jobs;

use App\Events\PayrollRunProgressUpdated;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PayrollComputationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FinalizePayrollRunJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(
        public int $payrollRunId,
        public int $actorUserId
    ) {
        $this->onQueue('payroll-compute');
    }

    public function handle(PayrollComputationService $computationService): void
    {
        $lock = Cache::lock("payroll_run_finalize:{$this->payrollRunId}", 300);
        if (! $lock->get()) {
            Log::info("FinalizePayrollRunJob: lock busy for payroll run #{$this->payrollRunId}, skipping duplicate execution.");

            return;
        }

        try {
            $run = PayrollRun::with('policy')->findOrFail($this->payrollRunId);
            if ($run->status !== PayrollRun::STATUS_APPROVED) {
                Log::info("FinalizePayrollRunJob: skipped run #{$this->payrollRunId} in status '{$run->status}'.");

                return;
            }

            $actor = User::findOrFail($this->actorUserId);
            $finalized = $computationService->finalizeRun($run, $actor);

            try {
                AuditService::log('payroll_run.finalized', $finalized, "Finalized payroll run {$finalized->run_code}");
            } catch (\Throwable $e) {
                Log::warning("FinalizePayrollRunJob: audit log skipped for run #{$finalized->id}: {$e->getMessage()}");
            }

            try {
                $total = (int) $finalized->total_employees;
                event(new PayrollRunProgressUpdated(
                    $finalized->id,
                    PayrollRun::STATUS_FINALIZED,
                    $total,
                    $total,
                    100.0,
                    (int) $finalized->blocking_anomalies_count
                ));
            } catch (\Throwable) {
                // Broadcast failures should never fail finalization
            }
        } catch (\Throwable $e) {
            Log::error("FinalizePayrollRunJob failed for run #{$this->payrollRunId}: {$e->getMessage()}", ['exception' => $e]);
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
