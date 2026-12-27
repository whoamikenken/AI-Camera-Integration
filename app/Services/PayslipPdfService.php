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
     * Supports optional user/owner PDF password encryption when CPDF canvas is available.
     */
    public function renderPdfBinary(Payslip $payslip, ?string $password = null): ?string
    {
        $html = $this->renderHtml($payslip);

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'portrait');

            if ($password !== null && $password !== '') {
                $dompdf = $pdf->getDomPDF();
                $dompdf->render();
                $canvas = $dompdf->getCanvas();
                if ($canvas && method_exists($canvas, 'get_cpdf')) {
                    $cpdf = $canvas->get_cpdf();
                    if ($cpdf && method_exists($cpdf, 'setEncryption')) {
                        $cpdf->setEncryption($password, $password, ['print']);
                    }
                }
            }

            return $pdf->output();
        }

        return null;
    }

    /**
     * Store generated payslip PDF on local storage disk and return the relative path.
     */
    public function storePdf(Payslip $payslip, ?string $password = null): ?string
    {
        $path = "payslips/{$payslip->payslip_number}.pdf";
        $binary = $this->renderPdfBinary($payslip, $password);

        if ($binary !== null) {
            Storage::disk('local')->put($path, $binary);

            return $path;
        }

        return null;
    }
}
