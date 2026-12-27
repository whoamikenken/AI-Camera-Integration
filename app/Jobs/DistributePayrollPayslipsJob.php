<?php

namespace App\Jobs;

use App\Mail\PayslipDistributedMail;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\UserBotSubscription;
use App\Services\AuditService;
use App\Services\PayslipPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DistributePayrollPayslipsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @param  array<int, string>  $channels  Supported: 'email', 'telegram', 'viber'
     */
    public function __construct(
        public readonly int $payrollRunId,
        public readonly array $channels = ['email'],
        public readonly bool $passwordProtect = false,
        public readonly ?int $initiatedBy = null,
    ) {
        $this->onQueue('payroll-compute');
    }

    public function handle(PayslipPdfService $pdfService): void
    {
        $run = PayrollRun::find($this->payrollRunId);
        if (! $run) {
            Log::warning("DistributePayrollPayslipsJob: PayrollRun #{$this->payrollRunId} not found.");

            return;
        }

        if (! in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID], true)) {
            Log::warning("DistributePayrollPayslipsJob: Refusing to distribute payslips for run {$run->run_code} in status {$run->status}.");

            return;
        }

        $normalizedChannels = array_values(array_unique(array_intersect(
            array_map(fn ($c) => strtolower(trim((string) $c)), $this->channels),
            ['email', 'telegram', 'viber']
        )));

        if (empty($normalizedChannels)) {
            $normalizedChannels = ['email'];
        }

        $wantsEmail = in_array('email', $normalizedChannels, true);
        $botPlatforms = array_values(array_intersect($normalizedChannels, ['telegram', 'viber']));

        $payslips = Payslip::with(['employee.user', 'payrollRun', 'payrollItem'])
            ->where('payroll_run_id', $run->id)
            ->orderBy('id')
            ->get();

        $distributedCount = 0;

        foreach ($payslips as $payslip) {
            $employee = $payslip->employee;
            if (! $employee) {
                continue;
            }

            $deliveredChannels = [];

            try {
                if ($wantsEmail) {
                    $recipientEmail = $employee->work_email
                        ?: ($employee->personal_email ?: $employee->user?->email);

                    if ($recipientEmail) {
                        $password = $this->passwordProtect
                            ? ($employee->employee_code ?: $payslip->payslip_number)
                            : null;

                        $pdfBinary = null;
                        try {
                            $pdfBinary = $pdfService->renderPdfBinary($payslip, $password);
                        } catch (\Throwable $pdfErr) {
                            Log::warning("DistributePayrollPayslipsJob: PDF render failed for payslip #{$payslip->id}: {$pdfErr->getMessage()}");
                        }

                        Mail::to($recipientEmail)->send(new PayslipDistributedMail(
                            payslip: $payslip,
                            pdfBinary: $pdfBinary,
                            isPasswordProtected: $this->passwordProtect && $pdfBinary !== null,
                        ));

                        $deliveredChannels[] = 'email';
                    }
                }

                if (! empty($botPlatforms) && $employee->user_id) {
                    $subscriptions = UserBotSubscription::active()
                        ->where('user_id', $employee->user_id)
                        ->whereIn('platform', $botPlatforms)
                        ->get();

                    $snapshot = is_array($payslip->snapshot_payload) ? $payslip->snapshot_payload : [];
                    $netPay = number_format((float) ($snapshot['summary']['net_pay'] ?? $payslip->payrollItem?->net_pay ?? 0), 2);
                    $currency = $snapshot['currency'] ?? 'PHP';
                    $periodStart = is_string($payslip->period_start) ? $payslip->period_start : $payslip->period_start?->toDateString();
                    $periodEnd = is_string($payslip->period_end) ? $payslip->period_end : $payslip->period_end?->toDateString();

                    foreach ($subscriptions as $sub) {
                        SendAdminBotNotificationJob::dispatch(
                            subscriptionId: $sub->id,
                            payload: [
                                'title' => "Payslip Ready: {$payslip->payslip_number}",
                                'message' => "Your payslip for {$periodStart} to {$periodEnd} is ready. Net Pay: {$currency} {$netPay}.",
                                'level' => 'info',
                                'category' => 'payroll',
                                'action_url' => '/self-service',
                                'meta' => [
                                    'payslip_number' => $payslip->payslip_number,
                                    'run_code' => $run->run_code,
                                    'period' => "{$periodStart} to {$periodEnd}",
                                ],
                                'timestamp' => now()->toIso8601String(),
                            ],
                            platform: $sub->platform,
                        );
                        $deliveredChannels[] = $sub->platform;
                    }
                }

                if (! empty($deliveredChannels)) {
                    $payslip->update([
                        'distributed_at' => now(),
                        'distribution_channel' => implode(',', array_values(array_unique($deliveredChannels))),
                    ]);
                    $distributedCount++;
                }
            } catch (\Throwable $e) {
                Log::error("DistributePayrollPayslipsJob: Failed distributing payslip #{$payslip->id} ({$payslip->payslip_number}): {$e->getMessage()}");
            }
        }

        AuditService::log(
            'payroll_run.payslips_distributed',
            $run,
            "Distributed {$distributedCount} payslip(s) for {$run->run_code} via " . implode(', ', $normalizedChannels)
        );
    }
}
