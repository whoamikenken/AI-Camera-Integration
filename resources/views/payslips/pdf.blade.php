<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip {{ $payslip->payslip_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 20px;
        }
        .header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 14px;
            display: table;
            width: 100%;
        }
        .header-left { display: table-cell; vertical-align: top; }
        .header-right { display: table-cell; text-align: right; vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; }
        .doc-title { font-size: 14px; font-weight: bold; color: #4338ca; text-transform: uppercase; }
        .muted { color: #475569; font-size: 10px; }
        .grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .grid td { padding: 4px 8px; border: 1px solid #cbd5e1; vertical-align: top; }
        .label { font-weight: bold; color: #334155; font-size: 10px; text-transform: uppercase; }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            background: #f1f5f9;
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            margin-top: 10px;
        }
        table.lines { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.lines th, table.lines td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            font-size: 10.5px;
        }
        table.lines th { background: #f8fafc; text-align: left; color: #334155; }
        .text-right { text-align: right; }
        .totals-box {
            border: 2px solid #0f172a;
            background: #f8fafc;
            padding: 10px 12px;
            margin-top: 12px;
        }
        .net-pay { font-size: 15px; font-weight: bold; color: #047857; }
        @media print {
            body { background: #ffffff !important; color: #0f172a !important; }
        }
    </style>
</head>
<body>
@php
    $payload = $payslip->snapshot_payload ?? [];
    $company = $payload['company'] ?? [];
    $run = $payload['run'] ?? [];
    $emp = $payload['employee'] ?? [];
    $att = $payload['attendance'] ?? [];
    $earnings = $payload['earnings'] ?? [];
    $deductions = $payload['deductions'] ?? [];
    $totals = $payload['totals'] ?? [];
    $ytd = $payload['ytd_summary'] ?? [];
@endphp

    <div class="header">
        <div class="header-left">
            <div class="company-name">{{ $company['name'] ?? 'Intelligent AI Camera Hub' }}</div>
            @if(!empty($company['address']))
                <div class="muted">{{ $company['address'] }}</div>
            @endif
        </div>
        <div class="header-right">
            <div class="doc-title">Official Payslip</div>
            <div class="muted">No: {{ $payslip->payslip_number }}</div>
            <div class="muted">Run: {{ $run['run_code'] ?? 'N/A' }}</div>
        </div>
    </div>

    <table class="grid">
        <tr>
            <td style="width: 50%;">
                <div class="label">Employee</div>
                <div><strong>{{ $emp['full_name'] ?? 'Employee' }}</strong> ({{ $emp['employee_code'] ?? '' }})</div>
                <div class="muted">{{ $emp['department'] ?? 'General' }} &bull; {{ $emp['designation'] ?? 'Staff' }}</div>
                <div class="muted">Pay Basis: {{ strtoupper((string) ($emp['pay_basis'] ?? 'monthly')) }} &bull; Tax: {{ strtoupper((string) ($emp['tax_status'] ?? 'standard')) }}</div>
            </td>
            <td style="width: 50%;">
                <div class="label">Pay Period &amp; Disbursement</div>
                <div><strong>{{ $run['period_start'] ?? $payslip->period_start }}</strong> to <strong>{{ $run['period_end'] ?? $payslip->period_end }}</strong></div>
                <div class="muted">Cycle: {{ ucfirst((string) ($run['cycle_type'] ?? 'bi-monthly')) }} &bull; Pay Date: {{ $run['pay_date'] ?? $payslip->pay_date ?? 'N/A' }}</div>
                <div class="muted">Method: {{ strtoupper((string) ($emp['payment_method'] ?? 'bank_transfer')) }} {{ !empty($emp['bank_name']) ? '('.$emp['bank_name'].' ****'.($emp['bank_account_last4'] ?? '').')' : '' }}</div>
            </td>
        </tr>
    </table>

    <div class="section-title">Attendance Summary</div>
    <table class="lines">
        <tr>
            <th>Scheduled</th>
            <th>Present</th>
            <th>Half Days</th>
            <th>Paid Leave</th>
            <th>Absent</th>
            <th>Late (min)</th>
            <th>Undertime (min)</th>
            <th>OT (min)</th>
            <th>ND (min)</th>
        </tr>
        <tr>
            <td class="text-right">{{ number_format((float) ($att['scheduled_days'] ?? 0), 2) }}</td>
            <td class="text-right">{{ number_format((float) ($att['present_days'] ?? 0), 2) }}</td>
            <td class="text-right">{{ number_format((float) ($att['half_days'] ?? 0), 2) }}</td>
            <td class="text-right">{{ number_format((float) ($att['paid_leave_days'] ?? 0), 2) }}</td>
            <td class="text-right">{{ number_format((float) ($att['absent_days'] ?? 0), 2) }}</td>
            <td class="text-right">{{ (int) ($att['late_minutes'] ?? 0) }}</td>
            <td class="text-right">{{ (int) ($att['undertime_minutes'] ?? 0) }}</td>
            <td class="text-right">{{ (int) ($att['overtime_minutes'] ?? 0) }}</td>
            <td class="text-right">{{ (int) ($att['night_diff_minutes'] ?? 0) }}</td>
        </tr>
    </table>

    <div class="section-title">Earnings</div>
    <table class="lines">
        <thead>
            <tr>
                <th>Code</th>
                <th>Description</th>
                <th class="text-right">Qty</th>
                <th class="text-right">Rate</th>
                <th class="text-right">Mult</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($earnings as $line)
                <tr>
                    <td>{{ $line['code'] ?? '' }}</td>
                    <td>{{ $line['description'] ?? '' }}</td>
                    <td class="text-right">{{ number_format((float) ($line['quantity'] ?? 1), 2) }}</td>
                    <td class="text-right">{{ number_format((float) ($line['rate'] ?? 0), 4) }}</td>
                    <td class="text-right">{{ number_format((float) ($line['multiplier'] ?? 1), 2) }}</td>
                    <td class="text-right">{{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No earning lines recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Deductions</div>
    <table class="lines">
        <thead>
            <tr>
                <th>Code</th>
                <th>Description</th>
                <th class="text-right">Qty</th>
                <th class="text-right">Rate</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($deductions as $line)
                <tr>
                    <td>{{ $line['code'] ?? '' }}</td>
                    <td>{{ $line['description'] ?? '' }}</td>
                    <td class="text-right">{{ number_format((float) ($line['quantity'] ?? 1), 2) }}</td>
                    <td class="text-right">{{ number_format((float) ($line['rate'] ?? 0), 4) }}</td>
                    <td class="text-right">{{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No deductions recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="totals-box">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td>
                    <div><strong>Gross Pay:</strong> {{ number_format((float) ($totals['gross_pay'] ?? 0), 2) }}</div>
                    <div><strong>Total Deductions:</strong> {{ number_format((float) ($totals['total_deductions'] ?? 0), 2) }}</div>
                    @if((float) ($totals['arrears_carried_over'] ?? 0) > 0)
                        <div class="muted">Arrears Carried Over: {{ number_format((float) $totals['arrears_carried_over'], 2) }}</div>
                    @endif
                </td>
                <td class="text-right">
                    <div class="muted">NET PAY</div>
                    <div class="net-pay">{{ $emp['currency'] ?? 'PHP' }} {{ number_format((float) ($totals['net_pay'] ?? 0), 2) }}</div>
                    <div class="muted">YTD Gross: {{ number_format((float) ($ytd['ytd_gross'] ?? 0), 2) }} | YTD Tax: {{ number_format((float) ($ytd['ytd_tax'] ?? 0), 2) }} | YTD Net: {{ number_format((float) ($ytd['ytd_net'] ?? 0), 2) }}</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
