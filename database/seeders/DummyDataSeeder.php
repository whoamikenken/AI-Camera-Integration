<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Shift;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DummyDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Populates comprehensive dummy data for:
     * 1. Employee Management Module (Departments, Designations, Personnel Biometrics, Employees, Shifts)
     * 2. Leave Management Module (Leave Types, Leave Balances, Leave Requests)
     * 3. Visitor Management Module (Visitors, Watchlist Entries, Visits across lifecycle states)
     */
    public function run(): void
    {
        DevelopmentDemoSeeder::assertNotProduction(static::class);

        $faker = Faker::create('en_PH');

        $this->command->info('=====================================================');
        $this->command->info('  AI-Camera Hub: Populating Custom Dummy Dataset');
        $this->command->info('=====================================================');

        // =====================================================================
        // SECTION 1: Organizational Hierarchy & Infrastructure
        // =====================================================================
        $this->command->info('Step 1/5: Checking Organizational Structure...');

        $org = Organization::first();
        if (! $org) {
            $org = Organization::create([
                'name' => 'Pinnacle Technologies Inc.',
                'code' => 'PINNACLE',
                'is_active' => true,
            ]);
        }

        // Departments
        $deptDefs = [
            ['name' => 'Engineering', 'code' => 'ENG'],
            ['name' => 'Human Resources', 'code' => 'HR'],
            ['name' => 'Operations', 'code' => 'OPS'],
            ['name' => 'Security & Biometrics', 'code' => 'SEC'],
            ['name' => 'Finance & Accounting', 'code' => 'FIN'],
            ['name' => 'Product Management', 'code' => 'PROD'],
            ['name' => 'Information Technology', 'code' => 'IT'],
        ];

        $departments = collect();
        foreach ($deptDefs as $d) {
            $dept = Department::firstOrCreate(
                ['organization_id' => $org->id, 'code' => $d['code']],
                ['name' => $d['name'], 'is_active' => true]
            );
            $departments->push($dept);
        }

        // Locations
        $locDefs = [
            ['name' => 'Headquarters - Building A', 'code' => 'HQ-A', 'address' => '32nd Street, Bonifacio Global City, Taguig'],
            ['name' => 'Tech Center - Building B', 'code' => 'TC-B', 'address' => 'Ayala Avenue, Makati Central Business District'],
            ['name' => 'Logistics Facility - Gate 3', 'code' => 'LOG-3', 'address' => 'South Super Highway, Bicutan, Paranaque'],
        ];

        $locations = collect();
        foreach ($locDefs as $loc) {
            $location = Location::firstOrCreate(
                ['organization_id' => $org->id, 'code' => $loc['code']],
                ['name' => $loc['name'], 'address' => $loc['address'], 'is_active' => true]
            );
            $locations->push($location);
        }

        $designationList = [
            ['name' => 'Principal Software Architect', 'code' => 'ENG-ARCH'],
            ['name' => 'Senior Backend Engineer', 'code' => 'ENG-SR-BE'],
            ['name' => 'Senior Frontend Developer', 'code' => 'ENG-SR-FE'],
            ['name' => 'DevOps & Site Reliability Engineer', 'code' => 'ENG-SRE'],
            ['name' => 'QA Automation Specialist', 'code' => 'ENG-QA'],
            ['name' => 'HR Director', 'code' => 'HR-DIR'],
            ['name' => 'Talent Acquisition Partner', 'code' => 'HR-REC'],
            ['name' => 'People Operations Lead', 'code' => 'HR-OPS'],
            ['name' => 'Chief Operating Officer', 'code' => 'OPS-COO'],
            ['name' => 'Facilities & Physical Security Manager', 'code' => 'OPS-FAC'],
            ['name' => 'Operations Supervisor', 'code' => 'OPS-SUP'],
            ['name' => 'Chief Security Officer', 'code' => 'SEC-CSO'],
            ['name' => 'CCTV & Biometric Access Operator', 'code' => 'SEC-BIO'],
            ['name' => 'Security Patrol Lead', 'code' => 'SEC-LEAD'],
            ['name' => 'Finance Director', 'code' => 'FIN-DIR'],
            ['name' => 'Senior Financial Analyst', 'code' => 'FIN-SFA'],
            ['name' => 'Payroll Specialist', 'code' => 'FIN-PAY'],
            ['name' => 'Director of Product', 'code' => 'PROD-DIR'],
            ['name' => 'Product Owner - AI Vision', 'code' => 'PROD-AI'],
            ['name' => 'IT Infrastructure Specialist', 'code' => 'IT-INFRA'],
            ['name' => 'Helpdesk Technical Analyst', 'code' => 'IT-SUP'],
        ];

        $designations = collect();
        foreach ($designationList as $item) {
            $desig = Designation::firstOrCreate(
                ['organization_id' => $org->id, 'name' => $item['name']],
                ['code' => $item['code'], 'is_active' => true]
            );
            $designations->push($desig);
        }

        // Shifts
        $shifts = Shift::where('is_active', true)->get();
        if ($shifts->isEmpty()) {
            $shifts = collect([
                Shift::create([
                    'organization_id' => $org->id,
                    'name' => 'Regular Day Shift (9 AM - 6 PM)',
                    'code' => 'SHIFT-DAY',
                    'shift_start' => '09:00:00',
                    'shift_end' => '18:00:00',
                    'grace_period_minutes' => 15,
                    'half_day_threshold_hours' => 4.0,
                    'min_hours_full_day' => 8.0,
                    'is_overnight' => false,
                    'is_active' => true,
                ]),
                Shift::create([
                    'organization_id' => $org->id,
                    'name' => 'Morning Early Shift (7 AM - 4 PM)',
                    'code' => 'SHIFT-EARLY',
                    'shift_start' => '07:00:00',
                    'shift_end' => '16:00:00',
                    'grace_period_minutes' => 15,
                    'half_day_threshold_hours' => 4.0,
                    'min_hours_full_day' => 8.0,
                    'is_overnight' => false,
                    'is_active' => true,
                ]),
                Shift::create([
                    'organization_id' => $org->id,
                    'name' => 'Security Night Patrol (10 PM - 7 AM)',
                    'code' => 'SHIFT-NIGHT',
                    'shift_start' => '22:00:00',
                    'shift_end' => '07:00:00',
                    'grace_period_minutes' => 15,
                    'half_day_threshold_hours' => 4.0,
                    'min_hours_full_day' => 8.0,
                    'is_overnight' => true,
                    'is_active' => true,
                ]),
            ]);
        }

        $this->command->info("✓ Organization prerequisites ready: {$departments->count()} depts, {$designations->count()} designations, {$shifts->count()} shifts.");

        // =====================================================================
        // SECTION 2: Employee Data & Personnel Biometrics
        // =====================================================================
        $this->command->info('Step 2/5: Seeding Employee Workforce & Facial Profiles...');

        $existingEmployeeCount = Employee::count();
        $targetEmployeeCount = 30;
        $employeesToCreate = max(0, $targetEmployeeCount - $existingEmployeeCount);

        // Fetch existing managers or initialize pool
        $managerIds = Employee::limit(5)->pluck('id')->toArray();

        $lastEmp = Employee::orderBy('id', 'desc')->first();
        $startNum = 10001;
        if ($lastEmp && preg_match('/EMP-(\d+)/', $lastEmp->employee_code, $matches)) {
            $startNum = ((int) $matches[1]) + 1;
        }

        $employmentTypes = ['full-time', 'full-time', 'full-time', 'part-time', 'contract'];
        $employmentStatuses = ['active', 'active', 'active', 'active', 'on_leave'];

        $createdEmployees = collect();

        if ($employeesToCreate > 0) {
            $this->command->info("Creating {$employeesToCreate} new employee records with linked biometrics...");

            for ($i = 1; $i <= $employeesToCreate; $i++) {
                $currentNum = $startNum + $i - 1;
                $gender = $faker->randomElement([0, 1]); // 0 = male, 1 = female
                $genderStr = $gender === 0 ? 'male' : 'female';
                $firstName = $faker->firstName($genderStr);
                $lastName = $faker->lastName();
                $fullName = "{$firstName} {$lastName}";

                $department = $departments->random();
                $designation = $designations->random();

                $location = $locations->random();
                $shift = $shifts->random();

                $empCode = sprintf('EMP-%05d', $currentNum);
                $emailSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '.', $firstName . '.' . $lastName));
                $workEmail = "{$emailSlug}.{$currentNum}@camera.hub";
                $personalEmail = "{$emailSlug}.{$currentNum}.personal@" . $faker->freeEmailDomain();
                $phone = '+63 9' . $faker->numerify('## ### ####');

                // 1. Create linked Personnel entry without firing broadcast/queue events
                $maxCustomId = (Personnel::where('customize_id', '<', 900000)->max('customize_id') ?? 1000) + 1;
                $personnel = Personnel::withoutEvents(function () use ($faker, $fullName, $gender, $phone, $maxCustomId) {
                    return Personnel::create([
                        'customize_id' => $maxCustomId,
                        'person_uuid' => (string) Str::uuid(),
                        'name' => $fullName,
                        'person_type' => 0, // 0 = standard whitelist
                        'gender' => $gender,
                        'id_card' => $faker->numerify('#############'),
                        'tel_num' => $phone,
                        'address' => $faker->streetAddress() . ', ' . $faker->city(),
                        'mj_card_no' => $faker->numerify('##########'),
                        'birthday' => $faker->dateTimeBetween('-55 years', '-20 years')->format('Y-m-d'),
                        'valid_begin' => now()->subYears(2),
                        'valid_end' => now()->addYears(5),
                    ]);
                });

                // Manager hierarchy: first 4 employees act as managers for subsequent ones
                $managerId = null;
                if (! empty($managerIds) && ($i > 4 || count($managerIds) >= 4)) {
                    $managerId = $faker->randomElement($managerIds);
                }

                // 2. Create Employee record
                $employee = Employee::withoutEvents(function () use (
                    $personnel, $org, $department, $designation, $location, $managerId,
                    $shift, $empCode, $firstName, $lastName, $faker, $employmentTypes,
                    $employmentStatuses, $workEmail, $personalEmail, $phone
                ) {
                    return Employee::create([
                        'personnel_id' => $personnel->id,
                        'organization_id' => $org->id,
                        'department_id' => $department->id,
                        'designation_id' => $designation?->id,
                        'location_id' => $location?->id,
                        'reporting_manager_id' => $managerId,
                        'shift_id' => $shift?->id,
                        'employee_code' => $empCode,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'employment_type' => $faker->randomElement($employmentTypes),
                        'employment_status' => $faker->randomElement($employmentStatuses),
                        'date_of_joining' => $faker->dateTimeBetween('-4 years', '-1 month')->format('Y-m-d'),
                        'date_of_leaving' => null,
                        'work_email' => $workEmail,
                        'personal_email' => $personalEmail,
                        'phone' => $phone,
                        'emergency_contact_name' => $faker->name(),
                        'emergency_contact_phone' => '+63 9' . $faker->numerify('## ### ####'),
                    ]);
                });

                if (count($managerIds) < 5) {
                    $managerIds[] = $employee->id;
                }

                // 3. Assign Shift Schedule
                if ($shift && class_exists(EmployeeShiftAssignment::class)) {
                    EmployeeShiftAssignment::create([
                        'employee_id' => $employee->id,
                        'shift_id' => $shift->id,
                        'effective_from' => now()->subMonths(3)->startOfMonth()->toDateString(),
                        'effective_to' => null,
                        'assigned_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                    ]);
                }

                $createdEmployees->push($employee);
            }

            $this->command->info("✓ Successfully created {$employeesToCreate} employees with linked personnel biometrics.");
        } else {
            $this->command->info("✓ Workforce already contains {$existingEmployeeCount} employees. Utilizing existing personnel.");
        }

        // Ensure user accounts like employee@camera.hub and manager@camera.hub are linked to real employees
        $allEmployees = Employee::with(['department', 'designation'])->get();

        $employeeUser = User::where('email', 'employee@camera.hub')->first();
        if ($employeeUser && ! $employeeUser->employee()->exists()) {
            $targetEmp = $allEmployees->firstWhere('user_id', null) ?? $allEmployees->first();
            if ($targetEmp) {
                $targetEmp->update(['user_id' => $employeeUser->id]);
            }
        }

        $managerUser = User::where('email', 'manager@camera.hub')->first();
        if ($managerUser && ! $managerUser->employee()->exists()) {
            $targetMgr = $allEmployees->where('reporting_manager_id', null)->first() ?? $allEmployees->skip(1)->first();
            if ($targetMgr) {
                $targetMgr->update(['user_id' => $managerUser->id]);
            }
        }

        // =====================================================================
        // SECTION 3: Leave Management Module (Types, Balances, Requests)
        // =====================================================================
        $this->command->info('Step 3/5: Seeding Leave Policies, Balances & Requests...');

        $leaveTypeConfigs = [
            [
                'code' => 'VL',
                'name' => 'Vacation Leave',
                'max_days_per_year' => 15.0,
                'is_paid' => true,
                'is_carry_forward' => true,
                'max_carry_forward_days' => 5.0,
                'description' => 'Annual paid vacation leave for rest, leisure, and personal travel.',
                'is_active' => true,
            ],
            [
                'code' => 'SL',
                'name' => 'Sick Leave',
                'max_days_per_year' => 15.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Paid leave for illness, medical appointments, and medical recuperation.',
                'is_active' => true,
            ],
            [
                'code' => 'EL',
                'name' => 'Emergency Leave',
                'max_days_per_year' => 5.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Urgent time off for unanticipated personal or domestic emergencies.',
                'is_active' => true,
            ],
            [
                'code' => 'BL',
                'name' => 'Bereavement Leave',
                'max_days_per_year' => 3.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Compassionate leave granted upon the loss of an immediate family member.',
                'is_active' => true,
            ],
            [
                'code' => 'PL',
                'name' => 'Paternity Leave',
                'max_days_per_year' => 7.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Statutory paid paternity leave for married male employees.',
                'is_active' => true,
            ],
            [
                'code' => 'ML',
                'name' => 'Maternity Leave',
                'max_days_per_year' => 105.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Statutory paid maternity leave for female employees under labor law.',
                'is_active' => true,
            ],
            [
                'code' => 'CTO',
                'name' => 'Compensatory Time Off',
                'max_days_per_year' => 5.0,
                'is_paid' => true,
                'is_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'description' => 'Compensatory time off earned in lieu of weekend or holiday emergency coverage.',
                'is_active' => true,
            ],
        ];

        $leaveTypes = collect();
        foreach ($leaveTypeConfigs as $cfg) {
            $lt = LeaveType::updateOrCreate(
                ['code' => $cfg['code']],
                array_merge($cfg, ['organization_id' => $org->id])
            );
            $leaveTypes->push($lt);
        }
        $this->command->info("✓ Seeded {$leaveTypes->count()} Leave Types ({$leaveTypes->pluck('code')->implode(', ')}).");

        // Seed Leave Balances for all active employees for current year
        $currentYear = Carbon::now()->year;
        $allEmployees = Employee::all();
        $balanceCount = 0;

        foreach ($allEmployees as $emp) {
            foreach ($leaveTypes as $lt) {
                // Determine sensible carry-over for carry-forward types
                $carriedOver = $lt->is_carry_forward ? (float) $faker->randomElement([0.0, 1.5, 3.0, 5.0]) : 0.0;
                LeaveBalance::firstOrCreate(
                    [
                        'employee_id' => $emp->id,
                        'leave_type_id' => $lt->id,
                        'year' => $currentYear,
                    ],
                    [
                        'allocated' => (float) $lt->max_days_per_year,
                        'used' => 0.0,
                        'pending' => 0.0,
                        'carried_over' => $carriedOver,
                    ]
                );
                $balanceCount++;
            }
        }
        $this->command->info("✓ Seeded/verified {$balanceCount} annual leave balances across workforce for {$currentYear}.");

        // Seed Diverse Leave Requests across lifecycles
        $approverUser = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['super-admin', 'admin', 'hr-manager', 'manager']);
        })->first() ?? User::first();

        $vacationType = $leaveTypes->firstWhere('code', 'VL');
        $sickType = $leaveTypes->firstWhere('code', 'SL');
        $emergencyType = $leaveTypes->firstWhere('code', 'EL');
        $bereavementType = $leaveTypes->firstWhere('code', 'BL');
        $ctoType = $leaveTypes->firstWhere('code', 'CTO');

        $sampleLeavePlans = [
            // Approved Past Leaves
            [
                'type' => $vacationType,
                'days' => 3.0,
                'start_offset' => -25, // days from now
                'duration' => 3,
                'reason' => 'Annual family vacation trip to Palawan; flights booked.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $sickType,
                'days' => 2.0,
                'start_offset' => -14,
                'duration' => 2,
                'reason' => 'Severe acute bronchitis and fever. Doctor prescribed 48-hour bed rest.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $bereavementType,
                'days' => 3.0,
                'start_offset' => -40,
                'duration' => 3,
                'reason' => 'Passing of maternal grandmother. Traveling to family home in Iloilo.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $emergencyType,
                'days' => 1.0,
                'start_offset' => -5,
                'duration' => 1,
                'reason' => 'Severe flash flooding and road closures in residential neighborhood.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            // Approved Future Leaves
            [
                'type' => $vacationType,
                'days' => 4.0,
                'start_offset' => 10,
                'duration' => 4,
                'reason' => 'Scheduled holiday leave for wedding anniversary celebration.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $ctoType,
                'days' => 1.0,
                'start_offset' => 18,
                'duration' => 1,
                'reason' => 'Offset for emergency Saturday database migration maintenance window.',
                'status' => 'approved',
                'rejection' => null,
                'cancellation' => null,
            ],
            // Pending Leaves (Queue)
            [
                'type' => $vacationType,
                'days' => 2.0,
                'start_offset' => 5,
                'duration' => 2,
                'reason' => 'Extended weekend trip for personal renewal and family commitments.',
                'status' => 'pending',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $sickType,
                'days' => 1.0,
                'start_offset' => 3,
                'duration' => 1,
                'reason' => 'Scheduled surgical extraction of impacted wisdom tooth at St. Lukes.',
                'status' => 'pending',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $emergencyType,
                'days' => 1.0,
                'start_offset' => 7,
                'duration' => 1,
                'reason' => 'Urgent residential pipe replacement following municipal water repair advisory.',
                'status' => 'pending',
                'rejection' => null,
                'cancellation' => null,
            ],
            [
                'type' => $vacationType,
                'days' => 5.0,
                'start_offset' => 22,
                'duration' => 5,
                'reason' => 'Out-of-country tour with family (Japan trip scheduled months ahead).',
                'status' => 'pending',
                'rejection' => null,
                'cancellation' => null,
            ],
            // Rejected Leaves
            [
                'type' => $vacationType,
                'days' => 4.0,
                'start_offset' => -8,
                'duration' => 4,
                'reason' => 'Spontaneous beach road trip with former university colleagues.',
                'status' => 'rejected',
                'rejection' => 'Department staffing drops below critical 60% operational threshold due to concurrent quarterly audit.',
                'cancellation' => null,
            ],
            [
                'type' => $ctoType,
                'days' => 2.0,
                'start_offset' => 12,
                'duration' => 2,
                'reason' => 'Taking compensatory off for optional self-paced training seminar.',
                'status' => 'rejected',
                'rejection' => 'Compensatory leave applies only to verified weekend critical incident shifts, not training modules.',
                'cancellation' => null,
            ],
            // Cancelled Leaves
            [
                'type' => $vacationType,
                'days' => 3.0,
                'start_offset' => -2,
                'duration' => 3,
                'reason' => 'Planned domestic trip to Cebu for local festival.',
                'status' => 'cancelled',
                'rejection' => null,
                'cancellation' => 'Flight cancelled by carrier due to typhoon signal warnings. Postponed to next quarter.',
            ],
            [
                'type' => $emergencyType,
                'days' => 1.0,
                'start_offset' => 15,
                'duration' => 1,
                'reason' => 'Awaiting residential title notarization at local registry office.',
                'status' => 'cancelled',
                'rejection' => null,
                'cancellation' => 'Notary office appointment successfully moved to a weekend schedule.',
            ],
        ];

        $leaveRequestsCreated = 0;
        $eligibleEmployees = $allEmployees->sortBy('id')->values();

        foreach ($sampleLeavePlans as $idx => $plan) {
            $emp = $eligibleEmployees->get($idx % $eligibleEmployees->count());
            if (! $emp || ! $plan['type']) {
                continue;
            }

            $startDate = Carbon::today()->addDays($plan['start_offset']);
            // Ensure weekday start
            while ($startDate->isWeekend()) {
                $startDate->addDay();
            }
            $endDate = $startDate->copy()->addDays($plan['duration'] - 1);

            $leaveReq = LeaveRequest::firstOrCreate(
                [
                    'employee_id' => $emp->id,
                    'leave_type_id' => $plan['type']->id,
                    'start_date' => $startDate->toDateString(),
                    'reason' => $plan['reason'],
                ],
                [
                    'end_date' => $endDate->toDateString(),
                    'total_days' => $plan['days'],
                    'status' => $plan['status'],
                    'approved_by' => in_array($plan['status'], ['approved', 'rejected']) ? $approverUser?->id : null,
                    'rejection_reason' => $plan['rejection'],
                    'approved_at' => $plan['status'] === 'approved' ? $startDate->copy()->subDays(2) : ($plan['status'] === 'rejected' ? now()->subDays(3) : null),
                    'cancellation_reason' => $plan['cancellation'],
                    'cancelled_by' => $plan['status'] === 'cancelled' ? $approverUser?->id : null,
                    'cancelled_at' => $plan['status'] === 'cancelled' ? now()->subDay() : null,
                ]
            );

            // Update matching Leave Balance only when newly created
            if ($leaveReq->wasRecentlyCreated) {
                $bal = LeaveBalance::where('employee_id', $emp->id)
                    ->where('leave_type_id', $plan['type']->id)
                    ->where('year', $startDate->year)
                    ->first();

                if ($bal) {
                    if ($plan['status'] === 'approved') {
                        $bal->increment('used', $plan['days']);
                    } elseif ($plan['status'] === 'pending') {
                        $bal->increment('pending', $plan['days']);
                    }
                }
            }

            // If past approved leave, generate corresponding Attendance Records marked 'on_leave'
            if ($plan['status'] === 'approved' && $startDate->isPast()) {
                $period = CarbonPeriod::create($startDate, $endDate->min(Carbon::today()));
                foreach ($period as $dt) {
                    if (! $dt->isWeekend()) {
                        AttendanceRecord::updateOrCreate(
                            [
                                'employee_id' => $emp->id,
                                'date' => $dt->toDateString(),
                            ],
                            [
                                'shift_id' => $emp->shift_id,
                                'status' => 'on_leave',
                                'source' => 'manual',
                                'total_work_hours' => 0.0,
                                'overtime_hours' => 0.0,
                                'remarks' => "Approved {$plan['type']->name} (Req #{$leaveReq->id})",
                            ]
                        );
                    }
                }
            }

            $leaveRequestsCreated++;
        }

        $this->command->info("✓ Seeded {$leaveRequestsCreated} realistic leave requests across all lifecycle states.");

        // =====================================================================
        // SECTION 4: Visitor Management Module (Visitors, Watchlist, Visits)
        // =====================================================================
        $this->command->info('Step 4/5: Seeding Visitor Module (Profiles, Watchlist, Visits)...');

        $activeDevice = Device::first();
        $deviceId = $activeDevice?->device_id ?? '1026230';

        $visitorProfiles = [
            // Standard Legitimate Visitors
            [
                'first_name' => 'Johnathan',
                'last_name' => 'Vance',
                'email' => 'jvance@apexlogistics.ph',
                'phone' => '+63 917 234 5678',
                'company' => 'Apex Global Logistics',
                'id_type' => 'national_id',
                'id_number' => 'NID-8829103948',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Elena',
                'last_name' => 'Rostova',
                'email' => 'erostova@deloitte.com',
                'phone' => '+63 918 345 6789',
                'company' => 'Deloitte Advisory Philippines',
                'id_type' => 'passport',
                'id_number' => 'PASS-P9928120B',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Marcus',
                'last_name' => 'Chen',
                'email' => 'mchen@vertexcloud.tech',
                'phone' => '+63 919 456 7890',
                'company' => 'Vertex Cloud Infrastructure',
                'id_type' => 'driver_license',
                'id_number' => 'DL-N03-19-029384',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Sarah',
                'last_name' => 'Jenkins',
                'email' => 'sjenkins@starlightmedia.com',
                'phone' => '+63 920 567 8901',
                'company' => 'Starlight Creative Media',
                'id_type' => 'driver_license',
                'id_number' => 'DL-N02-21-992014',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'David',
                'last_name' => "O'Connor",
                'email' => 'doconnor@cisco.com',
                'phone' => '+63 921 678 9012',
                'company' => 'Cisco Systems Philippines',
                'id_type' => 'passport',
                'id_number' => 'PASS-USA-5829104',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Priya',
                'last_name' => 'Sharma',
                'email' => 'psharma.candidate@gmail.com',
                'phone' => '+63 922 789 0123',
                'company' => 'Independent Candidate',
                'id_type' => 'national_id',
                'id_number' => 'NID-9938102948',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Carlos',
                'last_name' => 'Mendez',
                'email' => 'cmendez@otiselevators.com',
                'phone' => '+63 923 890 1234',
                'company' => 'Otis Elevator Services',
                'id_type' => 'driver_license',
                'id_number' => 'DL-A01-18-552910',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Aisha',
                'last_name' => 'Al-Mansoor',
                'email' => 'amansoor@gulfcapital.ae',
                'phone' => '+63 924 901 2345',
                'company' => 'Gulf Capital Partners',
                'id_type' => 'passport',
                'id_number' => 'PASS-UAE-9281039',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Tyler',
                'last_name' => 'Brooks',
                'email' => 'tbrooks@bfp.gov.ph',
                'phone' => '+63 925 012 3456',
                'company' => 'Bureau of Fire Protection',
                'id_type' => 'national_id',
                'id_number' => 'GOV-BFP-2026-99',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Samantha',
                'last_name' => 'Reed',
                'email' => 'sreed@amazon.com',
                'phone' => '+63 926 123 4567',
                'company' => 'Amazon Web Services (AWS)',
                'id_type' => 'driver_license',
                'id_number' => 'DL-C04-20-449102',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Hiroshi',
                'last_name' => 'Tanaka',
                'email' => 'htanaka@nipponbiometrics.jp',
                'phone' => '+63 927 234 5678',
                'company' => 'Nippon Biometric Hardware Corp.',
                'id_type' => 'passport',
                'id_number' => 'PASS-JPN-TK88291',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'email' => 'msantos@manilawater.com',
                'phone' => '+63 928 345 6789',
                'company' => 'Manila Water Environmental Inspection',
                'id_type' => 'national_id',
                'id_number' => 'NID-7728192039',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Liam',
                'last_name' => 'Gallagher',
                'email' => 'lgallagher@highlandsecurity.co',
                'phone' => '+63 929 456 7890',
                'company' => 'Highland Turnstile Solutions',
                'id_type' => 'driver_license',
                'id_number' => 'DL-B02-22-192837',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Chloe',
                'last_name' => 'Dupont',
                'email' => 'cdupont@ccifrance-philippines.org',
                'phone' => '+63 930 567 8901',
                'company' => 'French Chamber of Commerce',
                'id_type' => 'passport',
                'id_number' => 'PASS-FRA-8829103',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Benjamin',
                'last_name' => 'Rivera',
                'email' => 'brivera@accenture.com',
                'phone' => '+63 931 678 9012',
                'company' => 'Accenture Philippines',
                'id_type' => 'driver_license',
                'id_number' => 'DL-N01-17-772910',
                'is_blocked' => false,
                'block_reason' => null,
            ],
            [
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'email' => 'ghopper.cloud@gmail.com',
                'phone' => '+63 932 789 0123',
                'company' => 'Candidate (Lead DevOps Engineer)',
                'id_type' => 'driver_license',
                'id_number' => 'DL-M05-23-441920',
                'is_blocked' => false,
                'block_reason' => null,
            ],

            // Watchlisted / Blocked Visitors (Security Watchlist)
            [
                'first_name' => 'Arthur',
                'last_name' => 'Pendelton',
                'email' => 'apendelton.rogue@protonmail.com',
                'phone' => '+63 933 890 1234',
                'company' => 'Rogue Telecoms Subcontractor',
                'id_type' => 'driver_license',
                'id_number' => 'DL-Z99-15-000129',
                'is_blocked' => true,
                'block_reason' => 'Apprehended tampering with server room optical fibre sensors on 2026-09-15. Escorted off site by campus security. Strictly denied access.',
            ],
            [
                'first_name' => 'Viktor',
                'last_name' => 'Drake',
                'email' => 'vdrake.covert@anonymous.net',
                'phone' => '+63 934 901 2345',
                'company' => 'Unknown External Entity',
                'id_type' => 'passport',
                'id_number' => 'PASS-EXP-0019283',
                'is_blocked' => true,
                'block_reason' => 'Repeated badge tailgating and unauthorized credential cloning attempts at Building A turnstiles. Immediate security intervention required.',
            ],
        ];

        $seededVisitors = collect();
        foreach ($visitorProfiles as $vp) {
            $vis = Visitor::updateOrCreate(
                ['email' => $vp['email']],
                array_merge($vp, ['organization_id' => $org->id])
            );
            $seededVisitors->push($vis);
        }

        $this->command->info("✓ Seeded {$seededVisitors->count()} visitor profiles (including 2 security watchlist entries).");

        // Seed Visits across lifecycle states
        $hosts = $allEmployees->sortBy('id')->values();
        $visitsCreated = 0;

        $now = Carbon::now();
        $today = Carbon::today();

        // 1. Currently Checked-in Visits (Active on-site right now)
        $checkedInVisitors = $seededVisitors->where('is_blocked', false)->take(4);
        $badgeIdx = 101;

        foreach ($checkedInVisitors as $v) {
            $host = $hosts->random();
            $checkInTime = $now->copy()->subMinutes(rand(45, 180));
            $expectedDeparture = $checkInTime->copy()->addHours(rand(2, 4));

            // Create temporary personnel record to simulate camera facial recognition whitelist
            $maxTempCustomId = (Personnel::where('customize_id', '>=', 900000)->max('customize_id') ?? 900000) + 1;
            $tempPersonnel = Personnel::withoutEvents(function () use ($v, $checkInTime, $expectedDeparture, $maxTempCustomId) {
                return Personnel::firstOrCreate(
                    [
                        'name' => "{$v->first_name} {$v->last_name} (Visitor)",
                        'temp_valid' => 1,
                    ],
                    [
                        'customize_id' => $maxTempCustomId,
                        'person_uuid' => (string) Str::uuid(),
                        'person_type' => 0, // Whitelist
                        'valid_begin' => $checkInTime->copy()->startOfDay(),
                        'valid_end' => $expectedDeparture->copy()->endOfDay(),
                        'tel_num' => $v->phone,
                        'notes' => "Temporary visitor biometric access - Badge VIS-{$v->id}",
                    ]
                );
            });

            Visit::firstOrCreate(
                [
                    'visitor_id' => $v->id,
                    'status' => 'checked_in',
                ],
                [
                    'host_employee_id' => $host->id,
                    'personnel_id' => $tempPersonnel->id,
                    'device_id' => $deviceId,
                    'purpose' => $faker->randomElement(['meeting', 'client_visit', 'maintenance', 'vendor']),
                    'purpose_detail' => "On-site engagement regarding {$v->company} quarterly deliverables and technical review.",
                    'expected_arrival' => $checkInTime->copy()->subMinutes(15),
                    'expected_departure' => $expectedDeparture,
                    'check_in_time' => $checkInTime,
                    'check_out_time' => null,
                    'badge_number' => "VIS-{$badgeIdx}",
                    'nda_signed' => true,
                ]
            );

            $badgeIdx++;
            $visitsCreated++;
        }

        // 2. Expected Visits (Today & Tomorrow pre-registrations)
        $expectedVisitors = $seededVisitors->where('is_blocked', false)->skip(4)->take(5);
        foreach ($expectedVisitors as $v) {
            $host = $hosts->random();
            $arrival = $today->copy()->addHours(rand(10, 16))->addMinutes(rand(0, 50));
            $departure = $arrival->copy()->addHours(2);

            Visit::firstOrCreate(
                [
                    'visitor_id' => $v->id,
                    'status' => 'expected',
                ],
                [
                    'host_employee_id' => $host->id,
                    'personnel_id' => null,
                    'device_id' => $deviceId,
                    'purpose' => $faker->randomElement(['meeting', 'interview', 'vendor']),
                    'purpose_detail' => "Scheduled consultation with {$host->name} at {$host->department?->name} conference room.",
                    'expected_arrival' => $arrival,
                    'expected_departure' => $departure,
                    'check_in_time' => null,
                    'check_out_time' => null,
                    'badge_number' => null,
                    'nda_signed' => false,
                ]
            );
            $visitsCreated++;
        }

        // 3. Checked-out Visits (Completed visits from today and past 5 days)
        $completedVisitors = $seededVisitors->where('is_blocked', false)->skip(9)->take(5);
        foreach ($completedVisitors as $v) {
            $host = $hosts->random();
            $pastDayOffset = rand(0, 4);
            $visitDate = $today->copy()->subDays($pastDayOffset)->addHours(rand(9, 14));
            $checkIn = $visitDate->copy();
            $checkOut = $checkIn->copy()->addMinutes(rand(45, 150));

            Visit::firstOrCreate(
                [
                    'visitor_id' => $v->id,
                    'status' => 'checked_out',
                ],
                [
                    'host_employee_id' => $host->id,
                    'personnel_id' => null,
                    'device_id' => $deviceId,
                    'purpose' => $faker->randomElement(['meeting', 'maintenance', 'delivery', 'client_visit']),
                    'purpose_detail' => "Completed vendor inspection and site delivery for {$v->company}.",
                    'expected_arrival' => $checkIn->copy()->subMinutes(10),
                    'expected_departure' => $checkOut->copy()->addMinutes(30),
                    'check_in_time' => $checkIn,
                    'check_out_time' => $checkOut,
                    'badge_number' => "VIS-{$badgeIdx}",
                    'nda_signed' => true,
                ]
            );
            $badgeIdx++;
            $visitsCreated++;
        }

        // 4. Cancelled Visits
        $cancelledVisitors = $seededVisitors->where('is_blocked', false)->skip(14)->take(2);
        foreach ($cancelledVisitors as $v) {
            $host = $hosts->random();
            Visit::firstOrCreate(
                [
                    'visitor_id' => $v->id,
                    'status' => 'cancelled',
                ],
                [
                    'host_employee_id' => $host->id,
                    'personnel_id' => null,
                    'device_id' => $deviceId,
                    'purpose' => 'meeting',
                    'purpose_detail' => 'Exploratory architecture discovery sync.',
                    'expected_arrival' => $today->copy()->subDays(1)->setHour(14),
                    'expected_departure' => $today->copy()->subDays(1)->setHour(16),
                    'check_in_time' => null,
                    'check_out_time' => null,
                    'badge_number' => null,
                    'nda_signed' => false,
                    'cancellation_reason' => 'Host called into emergency offsite executive session. Pre-registration cancelled.',
                    'cancelled_by' => $approverUser?->id,
                    'cancelled_at' => $today->copy()->subDays(1)->setHour(12),
                ]
            );
            $visitsCreated++;
        }

        // 5. Rejected Visits (Security Watchlist Hits)
        $blockedVisitors = $seededVisitors->where('is_blocked', true);
        foreach ($blockedVisitors as $bv) {
            $host = $hosts->random();
            Visit::firstOrCreate(
                [
                    'visitor_id' => $bv->id,
                    'status' => 'rejected',
                ],
                [
                    'host_employee_id' => $host->id,
                    'personnel_id' => null,
                    'device_id' => $deviceId,
                    'purpose' => 'vendor',
                    'purpose_detail' => 'Unscheduled attempt to access Building A maintenance floor.',
                    'expected_arrival' => $today->copy()->subHours(3),
                    'expected_departure' => $today->copy()->subHours(1),
                    'check_in_time' => null,
                    'check_out_time' => null,
                    'badge_number' => null,
                    'nda_signed' => false,
                    'cancellation_reason' => "Security Policy Violation: {$bv->block_reason}",
                    'cancelled_by' => $approverUser?->id,
                    'cancelled_at' => $today->copy()->subHours(3),
                ]
            );
            $visitsCreated++;
        }

        $this->command->info("✓ Seeded {$visitsCreated} visits (active on-site, expected, completed, cancelled, rejected).");

        // =====================================================================
        // SECTION 5: Summary & Integrity Verification
        // =====================================================================
        $this->command->info('=====================================================');
        $this->command->info('  Dummy Dataset Seeding Completed Successfully!      ');
        $this->command->info('=====================================================');
        $this->command->info(sprintf(
            'Employees: %d | Leave Types: %d | Leave Requests: %d | Visitors: %d | Visits: %d',
            Employee::count(),
            LeaveType::count(),
            LeaveRequest::count(),
            Visitor::count(),
            Visit::count()
        ));
    }
}
