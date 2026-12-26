<?php

namespace Database\Seeders;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Shift;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class EmployeeModuleSeeder extends Seeder
{
    public function run(): void
    {
        $faker = Faker::create('en_PH');
        $faker->seed(20261220);

        $this->command?->info('=====================================================');
        $this->command?->info('  Seeding Employee Module Sample Data');
        $this->command?->info('=====================================================');

        $org = Organization::firstOrCreate(
            ['code' => 'PINNACLE-HQ'],
            [
                'name' => 'Pinnacle Technologies Inc.',
                'timezone' => 'Asia/Manila',
                'address' => 'Corporate Tower, Bonifacio Global City, Taguig',
                'is_active' => true,
            ]
        );

        $departments = Department::where('organization_id', $org->id)
            ->whereIn('code', ['EXEC', 'SWE', 'DEVOPS', 'AI-VISION', 'HR', 'FIN', 'OPS-SEC', 'SALES-MKT', 'PROD', 'IT'])
            ->get();
        if ($departments->isEmpty()) {
            $departments = Department::all();
        }

        $designations = Designation::all();
        $locations = Location::all();
        $shifts = Shift::all();
        $defaultDeviceId = Device::where('is_active', true)->value('device_id');

        // 1. Enrich all existing employees while preserving real names, codes & biometric photos
        $existingEmployees = Employee::with('personnel')->orderBy('id')->get();
        $managerIds = [];
        $employmentTypes = ['full-time', 'full-time', 'full-time', 'full-time', 'part-time', 'contract', 'intern'];

        $enrichedCount = 0;
        foreach ($existingEmployees as $idx => $emp) {
            $dept = $departments[$idx % $departments->count()];
            $desig = $designations->isNotEmpty() ? $designations[$idx % $designations->count()] : null;
            $loc = $locations->isNotEmpty() ? $locations[$idx % $locations->count()] : null;
            // Weight heavily toward Day Shift, with some Night & Flex shifts
            $shift = $shifts->isNotEmpty()
                ? ($idx % 7 === 0 && $shifts->count() > 1 ? $shifts[1] : ($idx % 5 === 0 && $shifts->count() > 2 ? $shifts[2] : $shifts[0]))
                : null;

            $firstSlug = Str::slug($emp->first_name ?: 'emp', '.');
            $lastSlug = Str::slug($emp->last_name ?: 'staff', '.');
            $baseEmail = trim("{$firstSlug}.{$lastSlug}", '.');
            $workEmail = $emp->work_email ?: "{$baseEmail}.{$emp->id}@pinnacle.test";
            $personalEmail = $emp->personal_email ?: "{$baseEmail}.{$emp->id}@gmail.com";
            $phone = $emp->phone ?: '+63 9' . $faker->numerify('## ### ####');

            // First 6 employees act as reporting managers
            $isManager = $idx < 6;
            $managerId = (!$isManager && !empty($managerIds))
                ? $managerIds[$idx % count($managerIds)]
                : null;

            $joinDate = ($emp->date_of_joining && $emp->date_of_joining->lt(now()->subDays(10)))
                ? $emp->date_of_joining
                : Carbon::now()->subDays($faker->numberBetween(60, 1200));

            $empType = $isManager ? 'full-time' : $employmentTypes[$idx % count($employmentTypes)];

            Employee::withoutEvents(function () use (
                $emp, $org, $dept, $desig, $loc, $shift, $managerId,
                $workEmail, $personalEmail, $phone, $joinDate, $empType, $faker
            ) {
                $emp->update([
                    'organization_id' => $emp->organization_id ?? $org->id,
                    'department_id' => $emp->department_id ?? $dept->id,
                    'designation_id' => $emp->designation_id ?? $desig?->id,
                    'location_id' => $emp->location_id ?? $loc?->id,
                    'shift_id' => $emp->shift_id ?? $shift?->id,
                    'reporting_manager_id' => $emp->reporting_manager_id ?? $managerId,
                    'work_email' => $workEmail,
                    'personal_email' => $personalEmail,
                    'phone' => $phone,
                    'employment_type' => $empType,
                    'date_of_joining' => $joinDate->toDateString(),
                    'emergency_contact_name' => $emp->emergency_contact_name ?: $faker->name(),
                    'emergency_contact_phone' => $emp->emergency_contact_phone ?: ('+63 9' . $faker->numerify('## ### ####')),
                ]);
            });

            if ($isManager) {
                $managerIds[] = $emp->id;
            }

            // Enrich linked personnel metadata without firing camera sync events
            if ($emp->personnel) {
                Personnel::withoutEvents(function () use ($emp, $phone, $faker) {
                    $emp->personnel->update([
                        'tel_num' => $emp->personnel->tel_num ?: $phone,
                        'id_card' => $emp->personnel->id_card ?: $faker->numerify('PH-####-####-####'),
                        'address' => $emp->personnel->address ?: ($faker->streetAddress() . ', Metro Manila'),
                        'birthday' => $emp->personnel->birthday ?: $faker->dateTimeBetween('-50 years', '-22 years')->format('Y-m-d'),
                    ]);
                });
            }

            $enrichedCount++;
        }

        $this->command?->info("✓ Enriched {$enrichedCount} existing employees with org hierarchy, shifts, contacts & managers.");

        // 2. Add 9 sample employees across all employment statuses & types for filter/UI testing
        $sampleProfiles = [
            ['code' => 'EMP-2001', 'first' => 'Mateo', 'last' => 'Reyes', 'type' => 'full-time', 'status' => 'probation', 'dept' => 'SWE'],
            ['code' => 'EMP-2002', 'first' => 'Sofia', 'last' => 'Mendoza', 'type' => 'full-time', 'status' => 'probation', 'dept' => 'AI-VISION'],
            ['code' => 'EMP-2003', 'first' => 'Gabriel', 'last' => 'Santos', 'type' => 'contract', 'status' => 'active', 'dept' => 'DEVOPS'],
            ['code' => 'EMP-2004', 'first' => 'Camille', 'last' => 'Villanueva', 'type' => 'part-time', 'status' => 'active', 'dept' => 'HR'],
            ['code' => 'EMP-2005', 'first' => 'Miguel', 'last' => 'Torres', 'type' => 'intern', 'status' => 'active', 'dept' => 'SWE'],
            ['code' => 'EMP-2006', 'first' => 'Isabella', 'last' => 'Cruz', 'type' => 'intern', 'status' => 'active', 'dept' => 'PROD'],
            ['code' => 'EMP-2007', 'first' => 'Rafael', 'last' => 'Bautista', 'type' => 'full-time', 'status' => 'suspended', 'dept' => 'OPS-SEC'],
            ['code' => 'EMP-2008', 'first' => 'Andrea', 'last' => 'Aquino', 'type' => 'full-time', 'status' => 'resigned', 'dept' => 'FIN'],
            ['code' => 'EMP-2009', 'first' => 'Marco', 'last' => 'Dela Cruz', 'type' => 'contract', 'status' => 'terminated', 'dept' => 'IT'],
        ];

        $createdExtras = 0;
        foreach ($sampleProfiles as $i => $sp) {
            if (Employee::where('employee_code', $sp['code'])->exists()) {
                continue;
            }

            $dept = Department::where('code', $sp['dept'])->first() ?? $departments->first();
            $desig = $designations->isNotEmpty() ? $designations[($i + 7) % $designations->count()] : null;
            $loc = $locations->isNotEmpty() ? $locations[$i % $locations->count()] : null;
            $shift = $shifts->isNotEmpty() ? $shifts[$i % $shifts->count()] : null;
            $phone = '+63 9' . $faker->numerify('## ### ####');
            $isBlacklisted = in_array($sp['status'], ['suspended', 'terminated', 'resigned'], true);

            $maxCustomId = (int) (Personnel::max('customize_id') ?? 1000) + 1;
            if ($maxCustomId >= 900000) {
                $maxCustomId = (int) (Personnel::where('customize_id', '<', 900000)->max('customize_id') ?? 1000) + 1;
            }

            $personnel = Personnel::withoutEvents(function () use ($sp, $maxCustomId, $phone, $isBlacklisted, $faker, $i) {
                return Personnel::create([
                    'customize_id' => $maxCustomId,
                    'person_uuid' => (string) Str::uuid(),
                    'name' => "{$sp['first']} {$sp['last']}",
                    'person_type' => $isBlacklisted ? 1 : 0,
                    'gender' => $i % 2,
                    'id_card' => $faker->numerify('PH-####-####-####'),
                    'tel_num' => $phone,
                    'address' => $faker->streetAddress() . ', Taguig City',
                    'birthday' => $faker->dateTimeBetween('-45 years', '-21 years')->format('Y-m-d'),
                    'temp_valid' => 0,
                    'valid_begin' => now()->subYear(),
                    'valid_end' => now()->addYears(5),
                    'effect_number' => 10000,
                    'notes' => "Sample Employee: {$sp['code']}",
                ]);
            });

            $emailSlug = strtolower(Str::slug("{$sp['first']}.{$sp['last']}", '.'));
            Employee::withoutEvents(function () use ($sp, $personnel, $org, $dept, $desig, $loc, $shift, $managerIds, $phone, $emailSlug, $isBlacklisted, $faker, $i) {
                Employee::create([
                    'personnel_id' => $personnel->id,
                    'organization_id' => $org->id,
                    'department_id' => $dept?->id,
                    'designation_id' => $desig?->id,
                    'location_id' => $loc?->id,
                    'shift_id' => $shift?->id,
                    'reporting_manager_id' => !empty($managerIds) ? $managerIds[$i % count($managerIds)] : null,
                    'employee_code' => $sp['code'],
                    'first_name' => $sp['first'],
                    'last_name' => $sp['last'],
                    'employment_type' => $sp['type'],
                    'employment_status' => $sp['status'],
                    'date_of_joining' => now()->subDays($sp['status'] === 'probation' ? 35 : $faker->numberBetween(120, 700))->toDateString(),
                    'date_of_leaving' => $isBlacklisted && $sp['status'] !== 'suspended' ? now()->subDays($faker->numberBetween(5, 30))->toDateString() : null,
                    'work_email' => "{$emailSlug}@pinnacle.test",
                    'personal_email' => "{$emailSlug}.personal@gmail.com",
                    'phone' => $phone,
                    'emergency_contact_name' => $faker->name(),
                    'emergency_contact_phone' => '+63 9' . $faker->numerify('## ### ####'),
                ]);
            });

            $createdExtras++;
        }

        $this->command?->info("✓ Created {$createdExtras} additional sample employees (probation, intern, contract, suspended, resigned, terminated).");

        // 3. Ensure every employee has an active EmployeeShiftAssignment
        $allEmployees = Employee::whereNotNull('shift_id')->get();
        $assignmentsCreated = 0;
        foreach ($allEmployees as $emp) {
            $exists = EmployeeShiftAssignment::where('employee_id', $emp->id)->exists();
            if (!$exists) {
                EmployeeShiftAssignment::create([
                    'employee_id' => $emp->id,
                    'shift_id' => $emp->shift_id,
                    'effective_from' => now()->startOfMonth()->toDateString(),
                    'effective_to' => null,
                    'assigned_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
                ]);
                $assignmentsCreated++;
            }
        }
        $this->command?->info("✓ Ensured {$assignmentsCreated} shift assignments across workforce.");

        // 4. Seed 2026 Holidays
        $holidays = [
            ['name' => "New Year's Day", 'date' => '2026-01-01', 'type' => 'public'],
            ['name' => 'Araw ng Kagitingan', 'date' => '2026-04-09', 'type' => 'public'],
            ['name' => 'Labor Day', 'date' => '2026-05-01', 'type' => 'public'],
            ['name' => 'Independence Day', 'date' => '2026-06-12', 'type' => 'public'],
            ['name' => 'Ninoy Aquino Day', 'date' => '2026-08-21', 'type' => 'company'],
            ['name' => 'National Heroes Day', 'date' => '2026-08-31', 'type' => 'public'],
            ['name' => "All Saints' Day", 'date' => '2026-11-01', 'type' => 'company'],
            ['name' => 'Bonifacio Day', 'date' => '2026-11-30', 'type' => 'public'],
            ['name' => 'Christmas Day', 'date' => '2026-12-25', 'type' => 'public'],
            ['name' => 'Rizal Day', 'date' => '2026-12-30', 'type' => 'public'],
        ];
        foreach ($holidays as $h) {
            Holiday::firstOrCreate(
                ['organization_id' => $org->id, 'date' => $h['date']],
                ['name' => $h['name'], 'type' => $h['type'], 'is_recurring' => true]
            );
        }
        $this->command?->info('✓ Seeded ' . count($holidays) . ' corporate holidays for 2026.');

        // 5. Seed 14 days of realistic AttendanceRecord & AttendancePunch history for active/probation employees
        $activeWorkforce = Employee::whereIn('employment_status', ['active', 'probation'])->with('shift')->get();
        $period = CarbonPeriod::create(now()->subDays(14)->startOfDay(), now()->startOfDay());
        $recordsCreated = 0;
        $punchesCreated = 0;

        foreach ($activeWorkforce as $empIdx => $emp) {
            foreach ($period as $day) {
                if ($day->isWeekend()) {
                    continue;
                }

                $dateStr = $day->toDateString();
                if (AttendanceRecord::where('employee_id', $emp->id)->whereDate('date', $dateStr)->exists()) {
                    continue;
                }

                $roll = ($empIdx * 17 + $day->day * 13) % 100;
                $isToday = $day->isToday();

                if ($roll < 5 && !$isToday) {
                    AttendanceRecord::create([
                        'employee_id' => $emp->id,
                        'date' => $dateStr,
                        'shift_id' => $emp->shift_id,
                        'total_work_hours' => 0,
                        'overtime_hours' => 0,
                        'status' => 'absent',
                        'is_late' => false,
                        'late_minutes' => 0,
                        'is_early_out' => false,
                        'early_out_minutes' => 0,
                        'source' => 'system_auto',
                        'remarks' => 'No biometric scan recorded',
                    ]);
                    $recordsCreated++;
                    continue;
                }

                if ($roll >= 5 && $roll < 10 && !$isToday) {
                    AttendanceRecord::create([
                        'employee_id' => $emp->id,
                        'date' => $dateStr,
                        'shift_id' => $emp->shift_id,
                        'total_work_hours' => 0,
                        'overtime_hours' => 0,
                        'status' => 'on_leave',
                        'is_late' => false,
                        'late_minutes' => 0,
                        'is_early_out' => false,
                        'early_out_minutes' => 0,
                        'source' => 'leave_system',
                        'remarks' => 'Approved leave',
                    ]);
                    $recordsCreated++;
                    continue;
                }

                $isLate = $roll >= 10 && $roll < 26;
                $lateMins = $isLate ? $faker->numberBetween(8, 45) : 0;
                $isHalfDay = !$isToday && $roll >= 26 && $roll < 30;
                $hasOvertime = !$isToday && $roll >= 82;

                $clockIn = $day->copy()->setTime(9, 0)->addMinutes($isLate ? $lateMins : -$faker->numberBetween(1, 20));
                $clockOut = null;
                $workHours = 0.0;
                $otHours = 0.0;
                $isEarlyOut = false;
                $earlyOutMins = 0;

                if (!$isToday) {
                    if ($isHalfDay) {
                        $clockOut = $clockIn->copy()->addHours(4);
                        $workHours = 4.0;
                        $isEarlyOut = true;
                        $earlyOutMins = 240;
                    } else {
                        $otMins = $hasOvertime ? $faker->numberBetween(45, 135) : 0;
                        $clockOut = $day->copy()->setTime(18, 0)->addMinutes($otMins + $faker->numberBetween(0, 12));
                        $totalMins = max(0, $clockIn->diffInMinutes($clockOut) - 60); // minus 1h lunch
                        $workHours = round($totalMins / 60, 2);
                        $otHours = $hasOvertime ? round($otMins / 60, 2) : 0.0;
                    }
                }

                $status = $isHalfDay ? 'half_day' : ($isLate ? 'late' : 'present');

                AttendanceRecord::create([
                    'employee_id' => $emp->id,
                    'date' => $dateStr,
                    'shift_id' => $emp->shift_id,
                    'first_clock_in' => $clockIn,
                    'last_clock_out' => $clockOut,
                    'total_work_hours' => $workHours,
                    'overtime_hours' => $otHours,
                    'status' => $status,
                    'is_late' => $isLate,
                    'late_minutes' => $lateMins,
                    'is_early_out' => $isEarlyOut,
                    'early_out_minutes' => $earlyOutMins,
                    'source' => 'camera_auto',
                ]);
                $recordsCreated++;

                AttendancePunch::create([
                    'employee_id' => $emp->id,
                    'device_id' => $defaultDeviceId,
                    'punch_time' => $clockIn,
                    'direction' => 'in',
                    'source' => 'camera_auto',
                ]);
                $punchesCreated++;

                if ($clockOut) {
                    AttendancePunch::create([
                        'employee_id' => $emp->id,
                        'device_id' => $defaultDeviceId,
                        'punch_time' => $clockOut,
                        'direction' => 'out',
                        'source' => 'camera_auto',
                    ]);
                    $punchesCreated++;
                }
            }
        }

        $this->command?->info("✓ Seeded {$recordsCreated} attendance records and {$punchesCreated} biometric punches across past 14 days.");
        $this->command?->info('Employee Module Seeding Completed Successfully!');
    }
}
