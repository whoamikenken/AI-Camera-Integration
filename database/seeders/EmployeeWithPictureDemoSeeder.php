<?php

namespace Database\Seeders;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonPeriod;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeeWithPictureDemoSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentDemoSeeder::assertNotProduction(static::class);

        $faker = Faker::create('en_PH');
        $faker->seed(20261222);

        $this->command?->info('=====================================================');
        $this->command?->info('  Seeding Attendance & Leave for Pictured Employees');
        $this->command?->info('=====================================================');

        // Only target employees who have a linked personnel record with a picture
        $picturedEmployees = Employee::with(['personnel', 'shift'])
            ->whereHas('personnel', function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('photo_path')->where('photo_path', '!=', '');
                })->orWhere(function ($sub) {
                    $sub->whereNotNull('photo_base64')->where('photo_base64', '!=', '');
                });
            })
            ->orderBy('id')
            ->get();

        if ($picturedEmployees->isEmpty()) {
            $this->command?->warn('No employees with pictures found. Nothing to seed.');
            return;
        }

        $this->command?->info("Found {$picturedEmployees->count()} employees with pictures.");

        $defaultDeviceId = Device::where('is_active', true)->value('device_id');
        $approver = User::where('email', 'hr@camera.hub')->first()
            ?? User::where('email', 'admin@camera.hub')->first()
            ?? User::first();
        $leaveTypes = LeaveType::where('is_active', true)->get()->keyBy('code');
        $year = (int) now()->year;

        // =====================================================================
        // 1. Attendance History (30 days back through today) for pictured staff
        // =====================================================================
        $period = CarbonPeriod::create(now()->subDays(30)->startOfDay(), now()->startOfDay());
        $attendanceCreated = 0;
        $punchesCreated = 0;

        foreach ($picturedEmployees as $empIdx => $emp) {
            foreach ($period as $day) {
                if ($day->isWeekend()) {
                    continue;
                }

                $dateStr = $day->toDateString();
                if (AttendanceRecord::where('employee_id', $emp->id)->whereDate('date', $dateStr)->exists()) {
                    continue;
                }

                $roll = ($empIdx * 23 + $day->day * 19 + $day->month * 7) % 100;
                $isToday = $day->isToday();

                if ($roll < 6 && ! $isToday) {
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
                    $attendanceCreated++;
                    continue;
                }

                if ($roll >= 6 && $roll < 12 && ! $isToday) {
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
                    $attendanceCreated++;
                    continue;
                }

                $isLate = $roll >= 12 && $roll < 28;
                $lateMins = $isLate ? $faker->numberBetween(7, 50) : 0;
                $isHalfDay = ! $isToday && $roll >= 28 && $roll < 33;
                $hasOvertime = ! $isToday && $roll >= 80;

                $clockIn = $day->copy()->setTime(9, 0)->addMinutes($isLate ? $lateMins : -$faker->numberBetween(2, 22));
                $clockOut = null;
                $workHours = 0.0;
                $otHours = 0.0;
                $isEarlyOut = false;
                $earlyOutMins = 0;

                if (! $isToday) {
                    if ($isHalfDay) {
                        $clockOut = $clockIn->copy()->addHours(4);
                        $workHours = 4.0;
                        $isEarlyOut = true;
                        $earlyOutMins = 240;
                    } else {
                        $otMins = $hasOvertime ? $faker->numberBetween(45, 150) : 0;
                        $clockOut = $day->copy()->setTime(18, 0)->addMinutes($otMins + $faker->numberBetween(0, 14));
                        $totalMins = max(0, $clockIn->diffInMinutes($clockOut) - 60);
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
                $attendanceCreated++;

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
        $this->command?->info("✓ Seeded {$attendanceCreated} attendance records and {$punchesCreated} biometric punches.");

        // =====================================================================
        // 2. Leave Balances for every pictured employee & active leave type
        // =====================================================================
        $balancesCreated = 0;
        foreach ($picturedEmployees as $emp) {
            foreach ($leaveTypes as $lt) {
                $balance = LeaveBalance::firstOrCreate(
                    [
                        'employee_id' => $emp->id,
                        'leave_type_id' => $lt->id,
                        'year' => $year,
                    ],
                    [
                        'allocated' => $lt->max_days_per_year,
                        'used' => 0,
                        'pending' => 0,
                        'carried_over' => $lt->is_carry_forward ? $faker->numberBetween(0, min(3, (int) $lt->max_carry_forward_days)) : 0,
                    ]
                );
                if ($balance->wasRecentlyCreated) {
                    $balancesCreated++;
                }
            }
        }
        $this->command?->info("✓ Ensured leave balances ({$balancesCreated} newly created for {$year}).");

        // =====================================================================
        // 3. Rich Leave Requests for pictured employees across statuses & types
        // =====================================================================
        $leaveScenarios = [
            ['code' => 'VL', 'days' => 2, 'status' => 'approved', 'offset' => -22, 'reason' => 'Family outing and personal rest days.'],
            ['code' => 'SL', 'days' => 1, 'status' => 'approved', 'offset' => -16, 'reason' => 'Flu symptoms and clinic consultation.'],
            ['code' => 'EL', 'days' => 1, 'status' => 'approved', 'offset' => -9, 'reason' => 'Urgent home plumbing repair requiring on-site supervision.'],
            ['code' => 'VL', 'days' => 3, 'status' => 'pending', 'offset' => 4, 'reason' => 'Scheduled holiday trip with family; turnover notes prepared.'],
            ['code' => 'CTO', 'days' => 1, 'status' => 'pending', 'offset' => 2, 'reason' => 'Offsetting weekend server maintenance shift.'],
            ['code' => 'SL', 'days' => 2, 'status' => 'pending', 'offset' => 1, 'reason' => 'Follow-up dental procedure and recovery.'],
            ['code' => 'VL', 'days' => 2, 'status' => 'rejected', 'offset' => 7, 'reason' => 'Requested time off during peak release freeze week.'],
            ['code' => 'BL', 'days' => 3, 'status' => 'approved', 'offset' => -18, 'reason' => 'Compassionate leave for immediate family member.'],
            ['code' => 'PL', 'days' => 3, 'status' => 'approved', 'offset' => -12, 'reason' => 'Statutory paternity leave following childbirth.'],
            ['code' => 'EL', 'days' => 1, 'status' => 'cancelled', 'offset' => -4, 'reason' => 'Resolved personal errand early; reported to office instead.'],
            ['code' => 'VL', 'days' => 2, 'status' => 'approved', 'offset' => 0, 'reason' => 'Approved year-end vacation leave.'],
            ['code' => 'SL', 'days' => 1, 'status' => 'approved', 'offset' => 0, 'reason' => 'Annual executive medical checkup.'],
        ];

        $leaveCreated = 0;
        // Ensure every pictured employee has at least 2 realistic leave requests total
        foreach ($picturedEmployees as $idx => $emp) {
            $existingCount = LeaveRequest::where('employee_id', $emp->id)->count();
            $needed = max(0, 2 - $existingCount);

            for ($n = 0; $n < $needed; $n++) {
                $sc = $leaveScenarios[($idx + $n * 5) % count($leaveScenarios)];
                $lt = $leaveTypes->get($sc['code']) ?? $leaveTypes->first();
                if (! $lt) {
                    continue;
                }

                $startDate = now()->addDays($sc['offset'])->startOfDay();
                $endDate = $startDate->copy()->addDays(max(0, $sc['days'] - 1));
                $status = $sc['status'];

                // Skip duplicate exact start date for same employee
                if (LeaveRequest::where('employee_id', $emp->id)->whereDate('start_date', $startDate->toDateString())->exists()) {
                    $startDate->addDays(10 + $n);
                    $endDate = $startDate->copy()->addDays(max(0, $sc['days'] - 1));
                }

                LeaveRequest::withoutEvents(function () use ($emp, $lt, $startDate, $endDate, $sc, $status, $approver) {
                    LeaveRequest::create([
                        'employee_id' => $emp->id,
                        'leave_type_id' => $lt->id,
                        'start_date' => $startDate->toDateString(),
                        'end_date' => $endDate->toDateString(),
                        'total_days' => $sc['days'],
                        'reason' => $sc['reason'],
                        'status' => $status,
                        'approved_by' => in_array($status, ['approved', 'rejected'], true) ? $approver?->id : null,
                        'approved_at' => in_array($status, ['approved', 'rejected'], true) ? $startDate->copy()->subDay()->setTime(10, 0) : null,
                        'rejection_reason' => $status === 'rejected' ? 'Insufficient team coverage during requested window.' : null,
                        'cancelled_by' => $status === 'cancelled' ? $approver?->id : null,
                        'cancelled_at' => $status === 'cancelled' ? $startDate->copy()->subHours(6) : null,
                        'cancellation_reason' => $status === 'cancelled' ? 'Withdrawn by employee.' : null,
                    ]);
                });

                // Keep LeaveBalance used/pending in sync
                $bal = LeaveBalance::where('employee_id', $emp->id)
                    ->where('leave_type_id', $lt->id)
                    ->where('year', $year)
                    ->first();
                if ($bal) {
                    if ($status === 'approved') {
                        $bal->used = min($bal->allocated + $bal->carried_over, $bal->used + $sc['days']);
                        $bal->save();
                    } elseif ($status === 'pending') {
                        $bal->pending = $bal->pending + $sc['days'];
                        $bal->save();
                    }
                }

                $leaveCreated++;
            }
        }
        $this->command?->info("✓ Seeded {$leaveCreated} leave requests for pictured employees (total leave requests: " . LeaveRequest::count() . ').');

        // =====================================================================
        // 4. Repair any null person_name values in access_logs linked to staff
        // =====================================================================
        $fixedLogs = 0;
        $fixedGuestLogs = 0;

        \App\Models\AccessLog::query()
            ->where(function ($q) {
                $q->whereNull('person_name')->orWhereRaw("TRIM(person_name) = ''");
            })
            ->whereNotNull('person_id')
            ->with('personnel:id,name')
            ->chunkById(200, function ($logs) use (&$fixedLogs) {
                foreach ($logs as $log) {
                    if ($log->personnel) {
                        $name = trim((string) $log->personnel->name);
                        $log->update(['person_name' => $name !== '' ? $name : 'Employee']);
                        $fixedLogs++;
                    }
                }
            });

        \App\Models\AccessLog::query()
            ->where(function ($q) {
                $q->whereNull('person_name')->orWhereRaw("TRIM(person_name) = ''");
            })
            ->whereNotNull('visitor_id')
            ->with('visitor:id,first_name,last_name')
            ->chunkById(200, function ($logs) use (&$fixedGuestLogs) {
                foreach ($logs as $log) {
                    if ($log->visitor) {
                        $name = trim(trim((string) $log->visitor->first_name) . ' ' . trim((string) $log->visitor->last_name));
                        $log->update(['person_name' => $name !== '' ? $name : 'Guest Visitor']);
                        $fixedGuestLogs++;
                    }
                }
            });

        if ($fixedLogs > 0 || $fixedGuestLogs > 0) {
            $this->command?->info("✓ Repaired {$fixedLogs} employee and {$fixedGuestLogs} visitor access log names.");
        }

        $this->command?->info('Employee With Picture Demo Seeding Finished!');
    }
}
