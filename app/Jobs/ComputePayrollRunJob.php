<?php

namespace App\Jobs;

use App\Events\PayrollRunProgressUpdated;
use App\Models\PayrollRun;
use App\Services\PayrollComputationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ComputePayrollRunJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(public int $payrollRunId)
    {
        $this->onQueue('payroll-compute');
    }

    public function handle(PayrollComputationService $computationService): void
    {
        $lock = Cache::lock("payroll_run:{$this->payrollRunId}", 300);
        if (! $lock->get()) {
            Log::info("ComputePayrollRunJob: lock busy for payroll run #{$this->payrollRunId}, skipping duplicate execution.");

            return;
        }

        try {
            $affected = DB::update(
                "UPDATE payroll_runs SET status = ?, updated_at = ? WHERE id = ? AND status IN ('DRAFT', 'COMPUTED', 'REVIEWED', 'FAILED')",
                [PayrollRun::STATUS_CALCULATING, now(), $this->payrollRunId]
            );

            if ($affected === 0) {
                Log::info("ComputePayrollRunJob: CAS transition skipped for payroll run #{$this->payrollRunId}.");

                return;
            }

            $run = PayrollRun::findOrFail($this->payrollRunId);

            try {
                event(new PayrollRunProgressUpdated($run->id, PayrollRun::STATUS_CALCULATING, 0, 0, 0.0, 0));
            } catch (\Throwable) {
            }

            $computationService->computeRun($run, function (int $processed, int $total) use ($run) {
                $pct = $total > 0 ? round(($processed / $total) * 100, 1) : 100.0;
                try {
                    event(new PayrollRunProgressUpdated($run->id, PayrollRun::STATUS_CALCULATING, $processed, $total, $pct, 0));
                } catch (\Throwable) {
                }
            });
        } catch (\Throwable $e) {
            PayrollRun::where('id', $this->payrollRunId)
                ->where('status', PayrollRun::STATUS_CALCULATING)
                ->update(['status' => PayrollRun::STATUS_FAILED]);

            try {
                event(new PayrollRunProgressUpdated($this->payrollRunId, PayrollRun::STATUS_FAILED, 0, 0, 0.0, 0));
            } catch (\Throwable) {
            }

            Log::error("ComputePayrollRunJob failed for run #{$this->payrollRunId}: {$e->getMessage()}", ['exception' => $e]);
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
