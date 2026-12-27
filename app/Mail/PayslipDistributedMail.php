<?php

namespace App\Mail;

use App\Models\Payslip;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayslipDistributedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Payslip $payslip,
        public readonly ?string $pdfBinary = null,
        public readonly bool $isPasswordProtected = false,
    ) {}

    public function envelope(): Envelope
    {
        $periodStart = is_string($this->payslip->period_start)
            ? $this->payslip->period_start
            : $this->payslip->period_start?->toDateString();
        $periodEnd = is_string($this->payslip->period_end)
            ? $this->payslip->period_end
            : $this->payslip->period_end?->toDateString();

        return new Envelope(
            subject: "Payslip {$this->payslip->payslip_number} ({$periodStart} to {$periodEnd})",
        );
    }

    public function content(): Content
    {
        $snapshot = is_array($this->payslip->snapshot_payload) ? $this->payslip->snapshot_payload : [];
        $employeeName = e($this->payslip->employee?->name
            ?? ($snapshot['employee']['name'] ?? 'Employee'));
        $netPay = number_format((float) ($snapshot['summary']['net_pay'] ?? $this->payslip->payrollItem?->net_pay ?? 0), 2);
        $currency = $snapshot['currency'] ?? 'PHP';

        $periodStart = is_string($this->payslip->period_start)
            ? $this->payslip->period_start
            : $this->payslip->period_start?->toDateString();
        $periodEnd = is_string($this->payslip->period_end)
            ? $this->payslip->period_end
            : $this->payslip->period_end?->toDateString();

        $passwordHint = $this->isPasswordProtected
            ? '<p style="color:#475569;font-size:13px;">The attached PDF is password-protected using your Employee Code.</p>'
            : '';

        $html = <<<HTML
<div style="font-family:sans-serif;color:#0f172a;max-width:600px;margin:0 auto;">
    <h2 style="margin-bottom:8px;">Payslip Ready</h2>
    <p>Hello {$employeeName},</p>
    <p>Your payslip <strong>{$this->payslip->payslip_number}</strong> for the pay period <strong>{$periodStart} to {$periodEnd}</strong> is now available.</p>
    <p><strong>Net Pay:</strong> {$currency} {$netPay}</p>
    {$passwordHint}
    <p style="color:#64748b;font-size:12px;margin-top:24px;">This is an automated payroll notification.</p>
</div>
HTML;

        return new Content(
            htmlString: $html,
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->pdfBinary === null || $this->pdfBinary === '') {
            return [];
        }

        return [
            Attachment::fromData(fn () => $this->pdfBinary, "payslip_{$this->payslip->payslip_number}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
