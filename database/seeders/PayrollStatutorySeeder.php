<?php

namespace Database\Seeders;

use App\Models\StatutoryContributionTable;
use App\Models\TaxBracket;
use Illuminate\Database\Seeder;

class PayrollStatutorySeeder extends Seeder
{
    public function run(): void
    {
        $effectiveFrom = '2023-01-01';

        // 1. PH TRAIN 2023 Progressive Withholding Tax Brackets (Monthly & Bi-Monthly)
        $monthlyBrackets = [
            ['order' => 1, 'min' => 0.00,      'max' => 20832.99,  'base' => 0.00,      'rate' => 0.000000],
            ['order' => 2, 'min' => 20833.00,  'max' => 33332.99,  'base' => 0.00,      'rate' => 0.150000],
            ['order' => 3, 'min' => 33333.00,  'max' => 66666.99,  'base' => 1875.00,   'rate' => 0.200000],
            ['order' => 4, 'min' => 66667.00,  'max' => 166666.99, 'base' => 8541.80,   'rate' => 0.250000],
            ['order' => 5, 'min' => 166667.00, 'max' => 666666.99, 'base' => 33541.80,  'rate' => 0.300000],
            ['order' => 6, 'min' => 666667.00, 'max' => null,      'base' => 183541.80, 'rate' => 0.350000],
        ];

        $biMonthlyBrackets = [
            ['order' => 1, 'min' => 0.00,      'max' => 10416.99,  'base' => 0.00,     'rate' => 0.000000],
            ['order' => 2, 'min' => 10417.00,  'max' => 16666.99,  'base' => 0.00,     'rate' => 0.150000],
            ['order' => 3, 'min' => 16667.00,  'max' => 33332.99,  'base' => 937.50,   'rate' => 0.200000],
            ['order' => 4, 'min' => 33333.00,  'max' => 83332.99,  'base' => 4270.70,  'rate' => 0.250000],
            ['order' => 5, 'min' => 83333.00,  'max' => 333332.99, 'base' => 16770.70, 'rate' => 0.300000],
            ['order' => 6, 'min' => 333333.00, 'max' => null,      'base' => 91770.70, 'rate' => 0.350000],
        ];

        foreach (['monthly' => $monthlyBrackets, 'bi-monthly' => $biMonthlyBrackets] as $freq => $rows) {
            foreach ($rows as $row) {
                TaxBracket::updateOrCreate(
                    [
                        'organization_id' => null,
                        'tax_regime' => 'PH_TRAIN_2023',
                        'period_frequency' => $freq,
                        'effective_from' => $effectiveFrom,
                        'bracket_order' => $row['order'],
                    ],
                    [
                        'effective_to' => null,
                        'min_taxable_income' => $row['min'],
                        'max_taxable_income' => $row['max'],
                        'base_tax' => $row['base'],
                        'excess_rate' => $row['rate'],
                        'is_active' => true,
                    ]
                );
            }
        }

        // 2. SSS Contribution Table (MSC PHP 4,000 to PHP 30,000 in 500 increments; 4.5% EE / 9.5% ER)
        $sssRows = [];
        for ($msc = 4000; $msc <= 30000; $msc += 500) {
            $min = $msc === 4000 ? 0.00 : ($msc - 250.00);
            $max = $msc === 30000 ? null : ($msc + 249.99);
            $sssRows[] = [
                'min_salary' => $min,
                'max_salary' => $max,
                'salary_credit' => (float) $msc,
            ];
        }

        foreach ($sssRows as $idx => $row) {
            StatutoryContributionTable::updateOrCreate(
                [
                    'organization_id' => null,
                    'scheme_code' => 'SSS',
                    'effective_from' => $effectiveFrom,
                    'min_salary' => $row['min_salary'],
                ],
                [
                    'name' => 'SSS MSC ' . number_format($row['salary_credit'], 0),
                    'effective_to' => null,
                    'basis_type' => 'basic_salary',
                    'max_salary' => $row['max_salary'],
                    'salary_credit' => $row['salary_credit'],
                    'employee_rate' => 0.045000,
                    'employee_fixed' => 0.00,
                    'employer_rate' => 0.095000,
                    'employer_fixed' => 0.00,
                    'floor_amount' => null,
                    'cap_amount' => null,
                    'bimonthly_split_rule' => 'split_50_50',
                    'is_active' => true,
                ]
            );
        }

        // 3. PhilHealth Contribution Table (5% total -> 2.5% EE / 2.5% ER, floor 250 EE, cap 2500 EE)
        StatutoryContributionTable::updateOrCreate(
            [
                'organization_id' => null,
                'scheme_code' => 'PHILHEALTH',
                'effective_from' => $effectiveFrom,
                'min_salary' => 0.00,
            ],
            [
                'name' => 'PhilHealth Premium (5% split 50/50)',
                'effective_to' => null,
                'basis_type' => 'basic_salary',
                'max_salary' => null,
                'salary_credit' => null,
                'employee_rate' => 0.025000,
                'employee_fixed' => 0.00,
                'employer_rate' => 0.025000,
                'employer_fixed' => 0.00,
                'floor_amount' => 250.00,
                'cap_amount' => 2500.00,
                'bimonthly_split_rule' => 'split_50_50',
                'is_active' => true,
            ]
        );

        // 4. Pag-IBIG (HDMF) Contribution Table (1%/2% up to 1500, 2% above, monthly EE cap 200.00 -> 100.00 per cutoff)
        StatutoryContributionTable::updateOrCreate(
            [
                'organization_id' => null,
                'scheme_code' => 'PAGIBIG',
                'effective_from' => $effectiveFrom,
                'min_salary' => 0.00,
            ],
            [
                'name' => 'Pag-IBIG Tier 1 (<= 1,500)',
                'effective_to' => null,
                'basis_type' => 'basic_salary',
                'max_salary' => 1500.00,
                'salary_credit' => null,
                'employee_rate' => 0.010000,
                'employee_fixed' => 0.00,
                'employer_rate' => 0.020000,
                'employer_fixed' => 0.00,
                'floor_amount' => null,
                'cap_amount' => 200.00,
                'bimonthly_split_rule' => 'split_50_50',
                'is_active' => true,
            ]
        );

        StatutoryContributionTable::updateOrCreate(
            [
                'organization_id' => null,
                'scheme_code' => 'PAGIBIG',
                'effective_from' => $effectiveFrom,
                'min_salary' => 1500.01,
            ],
            [
                'name' => 'Pag-IBIG Tier 2 (> 1,500)',
                'effective_to' => null,
                'basis_type' => 'basic_salary',
                'max_salary' => null,
                'salary_credit' => null,
                'employee_rate' => 0.020000,
                'employee_fixed' => 0.00,
                'employer_rate' => 0.020000,
                'employer_fixed' => 0.00,
                'floor_amount' => null,
                'cap_amount' => 200.00,
                'bimonthly_split_rule' => 'split_50_50',
                'is_active' => true,
            ]
        );
    }
}
