<?php

namespace App\Services;

use App\Models\Payslip;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

class PayslipPdfService
{
    public function renderHtml(Payslip $payslip): string
    {
        return View::make('payslips.pdf', ['payslip' => $payslip])->render();
    }

    /**
     * Render PDF binary content via barryvdh/laravel-dompdf, or return null if unavailable.
     */
    public function renderPdfBinary(Payslip $payslip): ?string
    {
        $html = $this->renderHtml($payslip);

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'portrait');

            return $pdf->output();
        }

        return null;
    }

    /**
     * Store generated payslip PDF on local storage disk and return the relative path.
     */
    public function storePdf(Payslip $payslip): ?string
    {
        $path = "payslips/{$payslip->payslip_number}.pdf";
        $binary = $this->renderPdfBinary($payslip);

        if ($binary !== null) {
            Storage::disk('local')->put($path, $binary);

            return $path;
        }

        return null;
    }
}
