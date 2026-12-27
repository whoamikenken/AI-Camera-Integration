<?php

namespace App\Services;

use App\Models\EmployeeCompensationProfile;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\StatutoryContributionTable;
use App\Support\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollDisbursementExportService
{
    public const BANK_FORMATS = ['generic', 'bdo', 'bpi'];

    public const STATUTORY_AGENCIES = ['all', 'sss', 'philhealth', 'pagibig', 'bir', 'withholding_tax'];

    /**
     * Stream a bank disbursement CSV or XLSX file for a FINALIZED or PAID payroll run.
     */
    public function streamBankDisbursement(
        PayrollRun $run,
        string $bankFormat = 'generic',
        string $fileFormat = 'csv',
        ?string $fundingAccount = null
    ): StreamedResponse {
        if (! in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID], true)) {
            throw new \DomainException("Bank disbursement export is only allowed for FINALIZED or PAID payroll runs (current: {$run->status}).");
        }

        $bankFormat = strtolower(trim($bankFormat));
        if (! in_array($bankFormat, self::BANK_FORMATS, true)) {
            throw new \InvalidArgumentException("Unsupported bank disbursement format '{$bankFormat}'.");
        }

        $fileFormat = strtolower(trim($fileFormat)) === 'xlsx' ? 'xlsx' : 'csv';

        ['headers' => $headers, 'rows' => $rows] = $this->buildBankDisbursementDataset($run, $bankFormat, $fundingAccount);

        $filename = "bank_disbursement_{$bankFormat}_{$run->run_code}.{$fileFormat}";

        if ($fileFormat === 'xlsx') {
            return $this->streamSingleSheetXlsx(
                sheetTitle: strtoupper($bankFormat) . ' Disbursement',
                headers: $headers,
                rows: $rows,
                filename: $filename
            );
        }

        return $this->streamCsv($headers, $rows, $filename);
    }

    /**
     * Build headers & rows for bank disbursement exports (generic, bdo, bpi).
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public function buildBankDisbursementDataset(
        PayrollRun $run,
        string $bankFormat = 'generic',
        ?string $fundingAccount = null
    ): array {
        $items = PayrollItem::with([
            'employee:id,employee_code,first_name,last_name',
            'compensationProfile',
        ])
            ->where('payroll_run_id', $run->id)
            ->where('net_pay', '>', 0)
            ->orderBy('id')
            ->get();

        // Preload fallback active compensation profiles for any item lacking compensation_profile_id
        $missingProfileEmpIds = $items
            ->filter(fn (PayrollItem $item) => $item->compensationProfile === null)
            ->pluck('employee_id')
            ->unique()
            ->values();

        $fallbackProfiles = $missingProfileEmpIds->isNotEmpty()
            ? EmployeeCompensationProfile::whereIn('employee_id', $missingProfileEmpIds)
                ->where('is_active', true)
                ->orderByDesc('effective_from')
                ->get()
                ->keyBy('employee_id')
            : collect();

        $payDateCarbon = $run->pay_date
            ? Carbon::parse($run->pay_date)
            : Carbon::parse($run->period_end);

        $headers = match ($bankFormat) {
            'bdo' => [
                'Account Number',
                'Account Name',
                'Amount',
                'Funding Account',
                'Transaction Date',
                'Remarks',
            ],
            'bpi' => [
                'Employee ID',
                'BPI Account Number',
                'Employee Name',
                'Credit Amount',
                'Value Date',
                'Batch Reference',
            ],
            default => [
                'Employee Code',
                'Employee Name',
                'Bank Name',
                'Account Name',
                'Account Number',
                'Payment Method',
                'Currency',
                'Net Pay',
                'Pay Date',
                'Reference',
            ],
        };

        $rows = [];
        foreach ($items as $item) {
            $emp = $item->employee;
            $profile = $item->compensationProfile ?? $fallbackProfiles->get($item->employee_id);
            $empCode = (string) ($emp?->employee_code ?? '');
            $empName = trim(($emp?->first_name ?? '') . ' ' . ($emp?->last_name ?? ''));
            $accountName = (string) ($profile?->bank_account_name ?: $empName);
            $accountNumber = (string) ($profile?->bank_account_number
                ?: ($profile?->bank_account_last4 ? '****' . $profile->bank_account_last4 : ''));
            $bankName = (string) ($profile?->bank_name ?? '');
            $paymentMethod = (string) ($profile?->payment_method ?? 'bank_transfer');
            $currency = (string) ($profile?->currency ?? 'PHP');
            $amountFormatted = number_format((float) $item->net_pay, 2, '.', '');

            if ($bankFormat === 'bdo') {
                $rows[] = [
                    $accountNumber,
                    $accountName,
                    $amountFormatted,
                    $fundingAccount ?? '',
                    $payDateCarbon->format('Ymd'),
                    "PAYROLL {$run->run_code} {$empCode}",
                ];
            } elseif ($bankFormat === 'bpi') {
                $rows[] = [
                    $empCode,
                    $accountNumber,
                    $accountName,
                    $amountFormatted,
                    $payDateCarbon->format('Y-m-d'),
                    $run->run_code,
                ];
            } else {
                $rows[] = [
                    $empCode,
                    $empName,
                    $bankName,
                    $accountName,
                    $accountNumber,
                    $paymentMethod,
                    $currency,
                    $amountFormatted,
                    $payDateCarbon->format('Y-m-d'),
                    $run->run_code,
                ];
            }
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * Stream monthly statutory remittance schedules (SSS, PhilHealth, Pag-IBIG, Withholding Tax)
     * aggregated from FINALIZED and PAID payroll runs for the given organization & month.
     */
    public function streamStatutoryRemittance(
        int $organizationId,
        int $year,
        int $month,
        string $agency = 'all',
        string $fileFormat = 'xlsx'
    ): StreamedResponse {
        $agency = strtolower(trim($agency));
        if ($agency === 'bir') {
            $agency = 'withholding_tax';
        }
        if (! in_array($agency, ['all', 'sss', 'philhealth', 'pagibig', 'withholding_tax'], true)) {
            throw new \InvalidArgumentException("Unsupported statutory agency '{$agency}'.");
        }

        $fileFormat = strtolower(trim($fileFormat)) === 'csv' ? 'csv' : 'xlsx';
        $records = $this->aggregateMonthlyStatutoryRecords($organizationId, $year, $month);

        $periodSlug = sprintf('%04d_%02d', $year, $month);
        $filename = "statutory_remittance_{$agency}_{$periodSlug}.{$fileFormat}";

        if ($fileFormat === 'csv') {
            ['headers' => $headers, 'rows' => $rows] = $this->formatStatutoryTable($records, $agency);

            return $this->streamCsv($headers, $rows, $filename);
        }

        return response()->streamDownload(function () use ($records, $agency) {
            $spreadsheet = new Spreadsheet;
            try {
                if ($agency === 'all') {
                    $sheetSpecs = [
                        'Summary' => 'all',
                        'SSS' => 'sss',
                        'PhilHealth' => 'philhealth',
                        'Pag-IBIG' => 'pagibig',
                        'Withholding Tax' => 'withholding_tax',
                    ];
                } else {
                    $title = match ($agency) {
                        'sss' => 'SSS',
                        'philhealth' => 'PhilHealth',
                        'pagibig' => 'Pag-IBIG',
                        'withholding_tax' => 'Withholding Tax',
                        default => 'Summary',
                    };
                    $sheetSpecs = [$title => $agency];
                }

                $first = true;
                foreach ($sheetSpecs as $sheetTitle => $specAgency) {
                    $sheet = $first ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
                    $first = false;
                    $sheet->setTitle($sheetTitle);

                    ['headers' => $headers, 'rows' => $rows] = $this->formatStatutoryTable($records, $specAgency);
                    $sheet->fromArray(CsvSanitizer::sanitizeRow($headers), null, 'A1');

                    $rowIdx = 2;
                    foreach ($rows as $row) {
                        $sheet->fromArray(CsvSanitizer::sanitizeRow($row), null, "A{$rowIdx}");
                        $rowIdx++;
                    }
                }

                $spreadsheet->setActiveSheetIndex(0);
                $writer = new Xlsx($spreadsheet);
                $writer->setPreCalculateFormulas(false);
                $writer->save('php://output');
            } finally {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Aggregate monthly statutory deductions & employer shares per employee from FINALIZED/PAID runs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function aggregateMonthlyStatutoryRecords(int $organizationId, int $year, int $month): array
    {
        $runIds = PayrollRun::where('organization_id', $organizationId)
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->whereIn('status', [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID])
            ->pluck('id');

        if ($runIds->isEmpty()) {
            return [];
        }

        $items = PayrollItem::with([
            'employee:id,employee_code,first_name,last_name',
            'compensationProfile',
            'lines',
        ])
            ->whereIn('payroll_run_id', $runIds)
            ->orderBy('employee_id')
            ->orderBy('id')
            ->get();

        $asOfDate = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $statutoryTables = $this->loadEffectiveStatutoryTables($organizationId, $asOfDate);

        $byEmployee = [];

        foreach ($items as $item) {
            $emp = $item->employee;
            if (! $emp) {
                continue;
            }
            $empId = $emp->id;
            $profile = $item->compensationProfile;

            if (! isset($byEmployee[$empId])) {
                $byEmployee[$empId] = [
                    'employee_code' => (string) $emp->employee_code,
                    'employee_name' => trim("{$emp->first_name} {$emp->last_name}"),
                    'sss_number' => (string) ($profile?->sss_number ?? ''),
                    'philhealth_number' => (string) ($profile?->philhealth_number ?? ''),
                    'pagibig_number' => (string) ($profile?->pagibig_number ?? ''),
                    'tin_number' => (string) ($profile?->tin_number ?? ''),
                    'base_monthly_salary' => (float) ($profile?->base_rate ?? $item->base_rate ?? 0),
                    'gross_pay' => 0.0,
                    'basic_pay' => 0.0,
                    'sss_ee' => 0.0,
                    'sss_er' => 0.0,
                    'philhealth_ee' => 0.0,
                    'philhealth_er' => 0.0,
                    'pagibig_ee' => 0.0,
                    'pagibig_er' => 0.0,
                    'withholding_tax' => 0.0,
                ];
            }

            $byEmployee[$empId]['gross_pay'] += (float) $item->gross_pay;
            $byEmployee[$empId]['basic_pay'] += (float) $item->basic_pay;

            $taxFromLines = 0.0;
            $hasTaxLine = false;

            foreach ($item->lines as $line) {
                $code = strtoupper((string) $line->code);
                $amount = (float) $line->amount;
                if ($code === 'SSS') {
                    $byEmployee[$empId]['sss_ee'] += $amount;
                } elseif ($code === 'PHILHEALTH') {
                    $byEmployee[$empId]['philhealth_ee'] += $amount;
                } elseif ($code === 'PAGIBIG') {
                    $byEmployee[$empId]['pagibig_ee'] += $amount;
                } elseif ($code === 'WITHHOLDING_TAX') {
                    $taxFromLines += $amount;
                    $hasTaxLine = true;
                }
            }

            $byEmployee[$empId]['withholding_tax'] += $hasTaxLine ? $taxFromLines : (float) $item->tax_deduction;
        }

        // Compute monthly employer shares from statutory contribution tables where employee share > 0
        foreach ($byEmployee as &$rec) {
            if ($rec['sss_ee'] > 0) {
                $rec['sss_er'] = $this->computeEmployerShare($statutoryTables, 'SSS', $rec['base_monthly_salary'], $rec['gross_pay']);
            }
            if ($rec['philhealth_ee'] > 0) {
                $rec['philhealth_er'] = $this->computeEmployerShare($statutoryTables, 'PHILHEALTH', $rec['base_monthly_salary'], $rec['gross_pay']);
            }
            if ($rec['pagibig_ee'] > 0) {
                $rec['pagibig_er'] = $this->computeEmployerShare($statutoryTables, 'PAGIBIG', $rec['base_monthly_salary'], $rec['gross_pay']);
            }

            foreach (['gross_pay', 'basic_pay', 'sss_ee', 'sss_er', 'philhealth_ee', 'philhealth_er', 'pagibig_ee', 'pagibig_er', 'withholding_tax'] as $key) {
                $rec[$key] = round((float) $rec[$key], 2);
            }
        }
        unset($rec);

        return array_values($byEmployee);
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private function formatStatutoryTable(array $records, string $agency): array
    {
        if ($agency === 'sss') {
            return [
                'headers' => ['Employee Code', 'Employee Name', 'SSS Number', 'Monthly Gross Pay', 'Employee Share (EE)', 'Employer Share (ER)', 'Total Remittance'],
                'rows' => array_map(fn (array $r) => [
                    $r['employee_code'],
                    $r['employee_name'],
                    $r['sss_number'],
                    number_format($r['gross_pay'], 2, '.', ''),
                    number_format($r['sss_ee'], 2, '.', ''),
                    number_format($r['sss_er'], 2, '.', ''),
                    number_format($r['sss_ee'] + $r['sss_er'], 2, '.', ''),
                ], $records),
            ];
        }

        if ($agency === 'philhealth') {
            return [
                'headers' => ['Employee Code', 'Employee Name', 'PhilHealth Number', 'Monthly Basic Pay', 'Employee Share (EE)', 'Employer Share (ER)', 'Total Remittance'],
                'rows' => array_map(fn (array $r) => [
                    $r['employee_code'],
                    $r['employee_name'],
                    $r['philhealth_number'],
                    number_format($r['basic_pay'], 2, '.', ''),
                    number_format($r['philhealth_ee'], 2, '.', ''),
                    number_format($r['philhealth_er'], 2, '.', ''),
                    number_format($r['philhealth_ee'] + $r['philhealth_er'], 2, '.', ''),
                ], $records),
            ];
        }

        if ($agency === 'pagibig') {
            return [
                'headers' => ['Employee Code', 'Employee Name', 'Pag-IBIG MID Number', 'Monthly Basic Pay', 'Employee Share (EE)', 'Employer Share (ER)', 'Total Remittance'],
                'rows' => array_map(fn (array $r) => [
                    $r['employee_code'],
                    $r['employee_name'],
                    $r['pagibig_number'],
                    number_format($r['basic_pay'], 2, '.', ''),
                    number_format($r['pagibig_ee'], 2, '.', ''),
                    number_format($r['pagibig_er'], 2, '.', ''),
                    number_format($r['pagibig_ee'] + $r['pagibig_er'], 2, '.', ''),
                ], $records),
            ];
        }

        if ($agency === 'withholding_tax') {
            return [
                'headers' => ['Employee Code', 'Employee Name', 'TIN', 'Monthly Gross Pay', 'Withholding Tax'],
                'rows' => array_map(fn (array $r) => [
                    $r['employee_code'],
                    $r['employee_name'],
                    $r['tin_number'],
                    number_format($r['gross_pay'], 2, '.', ''),
                    number_format($r['withholding_tax'], 2, '.', ''),
                ], $records),
            ];
        }

        // Consolidated 'all' summary
        return [
            'headers' => [
                'Employee Code',
                'Employee Name',
                'SSS Number',
                'PhilHealth Number',
                'Pag-IBIG Number',
                'TIN',
                'Monthly Gross Pay',
                'SSS (EE)',
                'SSS (ER)',
                'PhilHealth (EE)',
                'PhilHealth (ER)',
                'Pag-IBIG (EE)',
                'Pag-IBIG (ER)',
                'Withholding Tax',
                'Total Remittance',
            ],
            'rows' => array_map(fn (array $r) => [
                $r['employee_code'],
                $r['employee_name'],
                $r['sss_number'],
                $r['philhealth_number'],
                $r['pagibig_number'],
                $r['tin_number'],
                number_format($r['gross_pay'], 2, '.', ''),
                number_format($r['sss_ee'], 2, '.', ''),
                number_format($r['sss_er'], 2, '.', ''),
                number_format($r['philhealth_ee'], 2, '.', ''),
                number_format($r['philhealth_er'], 2, '.', ''),
                number_format($r['pagibig_ee'], 2, '.', ''),
                number_format($r['pagibig_er'], 2, '.', ''),
                number_format($r['withholding_tax'], 2, '.', ''),
                number_format(
                    $r['sss_ee'] + $r['sss_er']
                    + $r['philhealth_ee'] + $r['philhealth_er']
                    + $r['pagibig_ee'] + $r['pagibig_er']
                    + $r['withholding_tax'],
                    2,
                    '.',
                    ''
                ),
            ], $records),
        ];
    }

    /**
     * @return Collection<string, Collection<int, StatutoryContributionTable>>
     */
    private function loadEffectiveStatutoryTables(int $organizationId, string $asOfDate): Collection
    {
        $all = StatutoryContributionTable::where('is_active', true)
            ->where(function ($q) use ($organizationId) {
                $q->where('organization_id', $organizationId)
                    ->orWhereNull('organization_id');
            })
            ->whereDate('effective_from', '<=', $asOfDate)
            ->where(function ($q) use ($asOfDate) {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOfDate);
            })
            ->orderByDesc('effective_from')
            ->orderBy('min_salary')
            ->get();

        return $all->groupBy(fn ($r) => strtoupper((string) $r->scheme_code))
            ->map(function (Collection $rows) use ($organizationId) {
                $orgSpecific = $rows->where('organization_id', $organizationId);

                return $orgSpecific->isNotEmpty() ? $orgSpecific->values() : $rows->values();
            });
    }

    /**
     * @param  Collection<string, Collection<int, StatutoryContributionTable>>  $tables
     */
    private function computeEmployerShare(Collection $tables, string $schemeCode, float $monthlyBasic, float $grossPay): float
    {
        $rows = $tables->get(strtoupper($schemeCode));
        if (! $rows || $rows->isEmpty()) {
            return 0.0;
        }

        foreach ($rows as $row) {
            $basis = $row->basis_type === 'gross_pay' ? $grossPay : $monthlyBasic;
            $min = (float) $row->min_salary;
            $max = $row->max_salary !== null ? (float) $row->max_salary : INF;
            if ($basis >= $min && $basis <= $max) {
                $credit = $row->salary_credit !== null ? (float) $row->salary_credit : $basis;
                $er = round((float) $row->employer_fixed + ($credit * (float) $row->employer_rate), 2);
                if ($row->floor_amount !== null && $er > 0) {
                    $er = max((float) $row->floor_amount, $er);
                }
                if ($row->cap_amount !== null) {
                    $er = min((float) $row->cap_amount, $er);
                }

                return $er;
            }
        }

        return 0.0;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function streamCsv(array $headers, array $rows, string $filename): StreamedResponse
    {
        return response()->stream(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::sanitizeRow($headers));
            foreach ($rows as $row) {
                fputcsv($handle, CsvSanitizer::sanitizeRow($row));
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function streamSingleSheetXlsx(string $sheetTitle, array $headers, array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheetTitle, $headers, $rows) {
            $spreadsheet = new Spreadsheet;
            try {
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle(mb_substr($sheetTitle, 0, 31));
                $sheet->fromArray(CsvSanitizer::sanitizeRow($headers), null, 'A1');

                $rowIdx = 2;
                foreach ($rows as $row) {
                    $sheet->fromArray(CsvSanitizer::sanitizeRow($row), null, "A{$rowIdx}");
                    $rowIdx++;
                }

                $writer = new Xlsx($spreadsheet);
                $writer->setPreCalculateFormulas(false);
                $writer->save('php://output');
            } finally {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
