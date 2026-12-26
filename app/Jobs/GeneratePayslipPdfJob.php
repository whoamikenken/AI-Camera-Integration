<?php

namespace App\Jobs;

use App\Models\Payslip;
use App\Services\PayslipPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GeneratePayslipPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public int $payslipId)
    {
        $this->onQueue('payroll-compute');
    }

    public function handle(PayslipPdfService $pdfService): void
    {
        $payslip = Payslip::find($this->payslipId);
        if (! $payslip) {
            return;
        }

        if ($payslip->pdf_storage_path && Storage::disk('local')->exists($payslip->pdf_storage_path)) {
            return;
        }

        $pdfPath = $pdfService->storePdf($payslip);
        if ($pdfPath !== null) {
            $payslip->update(['pdf_storage_path' => $pdfPath]);
        } else {
            Log::warning("GeneratePayslipPdfJob: PDF engine unavailable for payslip #{$payslip->id}.");
        }
    }
}
