<?php

namespace Database\Seeders;

use App\Models\AccessGroup;
use App\Models\AccessLog;
use App\Models\BulkCampaign;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\DeviceCommand;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\RegularizationRequest;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompleteSystemDemoSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentDemoSeeder::assertNotProduction(static::class);

        $faker = Faker::create('en_PH');
        $faker->seed(20261221);

        $this->command?->info('=====================================================');
        $this->command?->info('  Seeding Remaining Modules for Complete System Demo');
        $this->command?->info('=====================================================');

        $org = Organization::first();
        $device = Device::first();

        if (! $device) {
            $this->command?->warn('No devices found in database. Skipping device-linked seeders.');
            return;
        }

        $admin = User::where('email', 'admin@camera.hub')->first() ?? User::first();
        $hrUser = User::where('email', 'hr@camera.hub')->first() ?? $admin;
        $securityUser = User::where('email', 'security@camera.hub')->first() ?? $admin;
        $departments = Department::all();
        $personnel = Personnel::all();
        $activeEmployees = Employee::whereIn('employment_status', ['active', 'probation'])->with('personnel')->get();
        $visits = Visit::with('visitor')->get();

        // =====================================================================
        // 1. Access Groups (+ device, department, personnel pivots)
        // =====================================================================
        $groupDefs = [
            [
                'code' => 'HQ-MAIN',
                'name' => 'HQ Main Entrance',
                'description' => 'Standard daytime access for all active employees entering the main lobby.',
                'is_active' => true,
            ],
            [
                'code' => 'EXEC-FLOOR',
                'name' => 'Executive Suite & Boardroom',
                'description' => 'Restricted floor access for leadership, executive assistants, and authorized guests.',
                'is_active' => true,
            ],
            [
                'code' => 'SERVER-ROOM',
                'name' => 'Server Room & Network Core',
                'description' => 'High-security biometric zone limited to DevOps, IT infrastructure, and CSO.',
                'is_active' => true,
            ],
            [
                'code' => 'DEV-LAB',
                'name' => 'AI Vision & Hardware Lab',
                'description' => 'Engineering lab access for software, QA, and AI vision teams.',
                'is_active' => true,
            ],
            [
                'code' => 'NIGHT-OPS',
                'name' => '24/7 Operations & Security',
                'description' => 'After-hours and weekend facility access for night-shift and patrol staff.',
                'is_active' => true,
            ],
        ];

        $accessGroupsCreated = 0;
        foreach ($groupDefs as $idx => $def) {
            $group = AccessGroup::withoutEvents(function () use ($def, $org) {
                return AccessGroup::firstOrCreate(
                    ['code' => $def['code']],
                    [
                        'organization_id' => $org?->id,
                        'name' => $def['name'],
                        'description' => $def['description'],
                        'is_active' => $def['is_active'],
                    ]
                );
            });

            if ($group->wasRecentlyCreated) {
                $accessGroupsCreated++;
            }

            $group->devices()->syncWithoutDetaching([$device->id]);

            if ($departments->isNotEmpty()) {
                $deptSlice = $def['code'] === 'HQ-MAIN'
                    ? $departments->pluck('id')->toArray()
                    : $departments->slice(($idx * 2) % $departments->count(), 3)->pluck('id')->toArray();
                if (! empty($deptSlice)) {
                    $group->departments()->syncWithoutDetaching($deptSlice);
                }
            }

            if ($personnel->isNotEmpty()) {
                $personSlice = $def['code'] === 'HQ-MAIN'
                    ? $personnel->pluck('id')->toArray()
                    : $personnel->slice(($idx * 5) % $personnel->count(), min(10, $personnel->count()))->pluck('id')->toArray();
                if (! empty($personSlice)) {
                    $group->personnel()->syncWithoutDetaching($personSlice);
                }
            }
        }
        $this->command?->info("✓ Access Groups ready ({$accessGroupsCreated} newly created, total: " . AccessGroup::count() . ").");

        // =====================================================================
        // 2. Device Alerts (24 entries across categories, severities, statuses)
        // =====================================================================
        if (DeviceAlert::count() === 0) {
            $alertTemplates = [
                ['type' => 'AREA_INTRUSION', 'operator' => 'AreaIntrusionPush', 'severity' => 'CRITICAL', 'title' => 'Unauthorized Area Intrusion', 'desc' => 'Motion and face detected inside restricted server vestibule outside business hours.'],
                ['type' => 'FIRE_SMOKE', 'operator' => 'FireSmokePush', 'severity' => 'CRITICAL', 'title' => 'Smoke Plume Detected', 'desc' => 'Optical analytics flagged potential smoke haze near Loading Bay camera zone.'],
                ['type' => 'TEMPERATURE_HIGH', 'operator' => 'TemperaturePush', 'severity' => 'CRITICAL', 'title' => 'Elevated Thermal Reading', 'desc' => 'Thermal threshold exceeded 38.4°C at Main Gate screening kiosk.'],
                ['type' => 'PPE_VIOLATION', 'operator' => 'PPEPush', 'severity' => 'WARNING', 'title' => 'Missing Safety Helmet', 'desc' => 'Individual entered logistics corridor without required hard hat PPE.'],
                ['type' => 'TRIPWIRE_INCURSION', 'operator' => 'TripwirePush', 'severity' => 'WARNING', 'title' => 'Perimeter Tripwire Crossed', 'desc' => 'Virtual line crossing triggered along North Service Entry boundary.'],
                ['type' => 'LEAVE_POST', 'operator' => 'LeavePostPush', 'severity' => 'WARNING', 'title' => 'Security Post Unattended', 'desc' => 'Assigned station remained unoccupied for more than 12 consecutive minutes.'],
                ['type' => 'OVERCROWDING', 'operator' => 'CrowdPush', 'severity' => 'WARNING', 'title' => 'Lobby Density Threshold Exceeded', 'desc' => 'Crowd count reached 24 persons in reception waiting zone (limit: 18).'],
                ['type' => 'PLATE_RECOGNITION', 'operator' => 'PlatePush', 'severity' => 'INFO', 'title' => 'Unregistered Vehicle Plate', 'desc' => 'Plate NGB-4821 approached Gate 1 without an active delivery reservation.'],
                ['type' => 'SAFETY_RIDE', 'operator' => 'SafetyRidePush', 'severity' => 'INFO', 'title' => 'Helmetless Rider Near Ramp', 'desc' => 'Scooter rider detected near pedestrian ramp without protective gear.'],
                ['type' => 'KITCHEN_HYGIENE', 'operator' => 'HygienePush', 'severity' => 'INFO', 'title' => 'Pantry Hygiene Reminder', 'desc' => 'Automated check flagged missing hairnet in breakroom prep area.'],
            ];

            $statuses = ['NEW', 'NEW', 'NEW', 'ACKNOWLEDGED', 'RESOLVED', 'DISMISSED'];
            $alertsCreated = 0;

            for ($i = 0; $i < 24; $i++) {
                $tpl = $alertTemplates[$i % count($alertTemplates)];
                // First 8 alerts are today so dashboard "Today" cards show live-looking metrics
                $capturedAt = $i < 8
                    ? now()->subMinutes(15 + $i * 42)
                    : now()->subDays($faker->numberBetween(1, 9))->subHours($faker->numberBetween(1, 14));

                $status = $i < 5 ? 'NEW' : $statuses[$i % count($statuses)];
                $isResolved = in_array($status, ['RESOLVED', 'DISMISSED'], true);

                DeviceAlert::create([
                    'device_id' => $device->device_id,
                    'alert_type' => $tpl['type'],
                    'operator' => $tpl['operator'],
                    'severity' => $tpl['severity'],
                    'title' => $tpl['title'],
                    'description' => $tpl['desc'],
                    'details' => [
                        'zone' => $faker->randomElement(['Main Lobby', 'Gate 1', 'Server Vestibule', 'North Perimeter', 'Loading Bay']),
                        'confidence' => $faker->numberBetween(82, 99),
                        'camera_name' => $device->name,
                        'demo_seed' => true,
                    ],
                    'status' => $status,
                    'resolved_at' => $isResolved ? $capturedAt->copy()->addMinutes($faker->numberBetween(10, 90)) : null,
                    'resolved_by' => $isResolved ? $securityUser?->id : null,
                    'captured_at' => $capturedAt,
                ]);
                $alertsCreated++;
            }
            $this->command?->info("✓ Seeded {$alertsCreated} device alerts.");
        } else {
            $this->command?->info('• Device alerts already populated (' . DeviceAlert::count() . ' rows). Skipping.');
        }

        // =====================================================================
        // 3. Device Commands (18 MQTT command history entries)
        // =====================================================================
        if (DeviceCommand::count() === 0) {
            $cmdDefs = [
                ['operator' => 'GetDeviceInformation', 'payload' => ['facesluiceId' => $device->device_id], 'response' => ['code' => 0, 'info' => ['DeviceName' => $device->name, 'Firmware' => 'v2.4.8', 'Result' => 0]]],
                ['operator' => 'SetSysTime', 'payload' => ['facesluiceId' => $device->device_id, 'time' => now()->format('Y-m-d H:i:s')], 'response' => ['code' => 0, 'info' => ['Result' => 0, 'Desc' => 'Clock synchronized']]],
                ['operator' => 'UpMQTTconfig', 'payload' => ['facesluiceId' => $device->device_id, 'KeepAlive' => 60, 'RecordUploadType' => 1, 'StrangerUploadType' => 1], 'response' => ['code' => 0, 'info' => ['Result' => 0]]],
                ['operator' => 'SearchPersonList', 'payload' => ['facesluiceId' => $device->device_id, 'PersonType' => 2, 'BeginNO' => 0, 'RequestCount' => 50], 'response' => ['code' => 0, 'info' => ['PersonNum' => $personnel->count(), 'Result' => 0]]],
                ['operator' => 'EditPerson', 'payload' => ['facesluiceId' => $device->device_id, 'customId' => 1001, 'name' => 'Kennedy Hipolito'], 'response' => ['code' => 0, 'info' => ['Result' => 0, 'AddErrNum' => 0]]],
                ['operator' => 'RebootDevice', 'payload' => ['facesluiceId' => $device->device_id], 'response' => ['code' => 0, 'info' => ['Result' => 0, 'Desc' => 'Reboot scheduled']]],
            ];

            $commandsCreated = 0;
            for ($i = 0; $i < 18; $i++) {
                $def = $cmdDefs[$i % count($cmdDefs)];
                $dispatchedAt = now()->subHours($i * 5 + 1);
                $status = $i === 0 ? 'pending' : ($i % 6 === 0 ? 'failed' : 'completed');

                DeviceCommand::create([
                    'device_id' => $device->id,
                    'message_id' => 'CMD-DEMO-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'operator' => $def['operator'],
                    'status' => $status,
                    'payload' => $def['payload'],
                    'response' => $status === 'completed' ? $def['response'] : ($status === 'failed' ? ['code' => 1, 'desc' => 'Device acknowledgment timeout after 10s'] : null),
                    'error_message' => $status === 'failed' ? 'Device acknowledgment timeout after 10s' : null,
                    'dispatched_at' => $dispatchedAt,
                    'completed_at' => $status === 'pending' ? null : $dispatchedAt->copy()->addSeconds($faker->numberBetween(1, 9)),
                ]);
                $commandsCreated++;
            }
            $this->command?->info("✓ Seeded {$commandsCreated} device commands.");
        } else {
            $this->command?->info('• Device commands already populated (' . DeviceCommand::count() . ' rows). Skipping.');
        }

        // =====================================================================
        // 4. Bulk Campaigns (8 entries across statuses & types)
        // =====================================================================
        if (BulkCampaign::count() === 0) {
            $campaigns = [
                ['type' => 'sync_personnel', 'total' => 40, 'processed' => 40, 'failed' => 0, 'status' => 'completed', 'error' => null, 'user' => $admin?->id, 'hours_ago' => 96],
                ['type' => 'update_mqtt_config', 'total' => 1, 'processed' => 1, 'failed' => 0, 'status' => 'completed', 'error' => null, 'user' => $admin?->id, 'hours_ago' => 72],
                ['type' => 'sync_personnel', 'total' => 15, 'processed' => 13, 'failed' => 2, 'status' => 'partial', 'error' => "Face quality too low for customId 1034\nTimeout waiting for Ack on customId 1039", 'user' => $hrUser?->id, 'hours_ago' => 48],
                ['type' => 'delete_personnel', 'total' => 3, 'processed' => 3, 'failed' => 0, 'status' => 'completed', 'error' => null, 'user' => $hrUser?->id, 'hours_ago' => 36],
                ['type' => 'reboot_fleet', 'total' => 1, 'processed' => 0, 'failed' => 1, 'status' => 'failed', 'error' => 'Broker disconnected before RebootDevice ack arrived', 'user' => $securityUser?->id, 'hours_ago' => 24],
                ['type' => 'sync_personnel', 'total' => 9, 'processed' => 9, 'failed' => 0, 'status' => 'completed', 'error' => null, 'user' => $hrUser?->id, 'hours_ago' => 10],
                ['type' => 'sync_personnel', 'total' => 12, 'processed' => 7, 'failed' => 0, 'status' => 'processing', 'error' => null, 'user' => $admin?->id, 'hours_ago' => 1],
                ['type' => 'update_mqtt_config', 'total' => 1, 'processed' => 0, 'failed' => 0, 'status' => 'pending', 'error' => null, 'user' => $admin?->id, 'hours_ago' => 0],
            ];

            foreach ($campaigns as $c) {
                $ts = now()->subHours($c['hours_ago']);
                $campaign = BulkCampaign::create([
                    'user_id' => $c['user'],
                    'campaign_type' => $c['type'],
                    'total_items' => $c['total'],
                    'processed_items' => $c['processed'],
                    'failed_items' => $c['failed'],
                    'status' => $c['status'],
                    'payload' => ['device_ids' => [$device->device_id], 'source' => 'demo_seed'],
                    'error_summary' => $c['error'],
                ]);
                DB::table('bulk_campaigns')->where('id', $campaign->id)->update([
                    'created_at' => $ts,
                    'updated_at' => $ts->copy()->addMinutes(2),
                ]);
            }
            $this->command?->info('✓ Seeded ' . count($campaigns) . ' bulk campaigns.');
        } else {
            $this->command?->info('• Bulk campaigns already populated (' . BulkCampaign::count() . ' rows). Skipping.');
        }

        // =====================================================================
        // 5. Regularization Requests (16 entries across all statuses)
        // =====================================================================
        if (RegularizationRequest::count() === 0 && $activeEmployees->isNotEmpty()) {
            $reasons = [
                'Biometric camera did not capture morning entry due to glare.',
                'Forgot to scan out after late client deployment meeting.',
                'Attended off-site vendor inspection in the morning.',
                'Main gate terminal was rebooting during shift start.',
                'Worked remotely in the morning and reported on-site after lunch.',
                'Power interruption caused temporary offline badge verification.',
            ];
            $regStatuses = ['pending', 'pending', 'pending', 'approved', 'approved', 'approved', 'rejected', 'cancelled'];
            $regCreated = 0;

            for ($i = 0; $i < 16; $i++) {
                $emp = $activeEmployees[$i % $activeEmployees->count()];
                $targetDate = now()->subDays($i + 1);
                if ($targetDate->isWeekend()) {
                    $targetDate->subDays(2);
                }

                $status = $regStatuses[$i % count($regStatuses)];
                $reqIn = $targetDate->copy()->setTime(9, 0);
                $reqOut = $targetDate->copy()->setTime(18, 0);

                RegularizationRequest::withoutEvents(function () use (
                    $emp, $targetDate, $reqIn, $reqOut, $reasons, $status, $hrUser, $i
                ) {
                    RegularizationRequest::create([
                        'employee_id' => $emp->id,
                        'date' => $targetDate->toDateString(),
                        'requested_in' => $reqIn,
                        'requested_out' => $reqOut,
                        'reason' => $reasons[$i % count($reasons)],
                        'status' => $status,
                        'approved_by' => in_array($status, ['approved', 'rejected'], true) ? $hrUser?->id : null,
                        'approved_at' => in_array($status, ['approved', 'rejected'], true) ? $targetDate->copy()->addDay()->setTime(11, 30) : null,
                        'rejection_reason' => $status === 'rejected' ? 'No corroborating gate log or manager note attached.' : null,
                        'cancelled_by' => $status === 'cancelled' ? $hrUser?->id : null,
                        'cancelled_at' => $status === 'cancelled' ? $targetDate->copy()->addHours(14) : null,
                        'cancellation_reason' => $status === 'cancelled' ? 'Duplicate request submitted by employee.' : null,
                    ]);
                });
                $regCreated++;
            }
            $this->command?->info("✓ Seeded {$regCreated} regularization requests.");
        } else {
            $this->command?->info('• Regularization requests already populated (' . RegularizationRequest::count() . ' rows). Skipping.');
        }

        // =====================================================================
        // 6. Access Logs enrichment (add 120 realistic logs over past 7 days)
        // =====================================================================
        $existingLogs = AccessLog::count();
        if ($existingLogs < 50 && $activeEmployees->isNotEmpty()) {
            $logsToAdd = 120;
            $logsCreated = 0;

            for ($i = 0; $i < $logsToAdd; $i++) {
                // Distribute across last 7 days, with ~25 today
                $dayOffset = $i < 25 ? 0 : $faker->numberBetween(1, 6);
                $capturedAt = now()->subDays($dayOffset)->setTime(
                    $i < 25 ? $faker->numberBetween(7, max(8, (int) now()->format('G'))) : $faker->numberBetween(7, 20),
                    $faker->numberBetween(0, 59),
                    $faker->numberBetween(0, 59)
                );
                if ($capturedAt->isFuture()) {
                    $capturedAt = now()->subMinutes($faker->numberBetween(2, 180));
                }

                // Mix: ~78% allowed employee, ~10% visitor, ~7% rejected, ~5% unregistered
                $roll = $i % 100;
                $visitorId = null;
                $visitId = null;

                if ($roll >= 78 && $roll < 88 && $visits->isNotEmpty()) {
                    $visit = $visits[$i % $visits->count()];
                    $visitor = $visit->visitor;
                    $personName = trim(($visitor?->first_name ?? '') . ' ' . ($visitor?->last_name ?? '')) ?: 'Guest Visitor';
                    $personId = null;
                    $customId = null;
                    $verifyStatus = 1;
                    $verifyType = 1;
                    $personType = 0;
                    $similarity = $faker->randomFloat(2, 86, 97);
                    $visitorId = $visitor?->id;
                    $visitId = $visit->id;
                } elseif ($roll >= 88 && $roll < 95) {
                    $emp = $activeEmployees[$i % $activeEmployees->count()];
                    $personName = $emp->name ?: trim("{$emp->first_name} {$emp->last_name}");
                    $personId = $emp->personnel?->id;
                    $customId = $emp->personnel?->customize_id;
                    $verifyStatus = 2; // Rejected
                    $verifyType = 1;
                    $personType = 1;
                    $similarity = $faker->randomFloat(2, 42, 68);
                } elseif ($roll >= 95) {
                    $personName = 'Unregistered Person';
                    $personId = null;
                    $customId = null;
                    $verifyStatus = 3; // Not Registered
                    $verifyType = 1;
                    $personType = 0;
                    $similarity = $faker->randomFloat(2, 20, 49);
                } else {
                    $emp = $activeEmployees[$i % $activeEmployees->count()];
                    $personName = $emp->name ?: trim("{$emp->first_name} {$emp->last_name}");
                    $personId = $emp->personnel?->id;
                    $customId = $emp->personnel?->customize_id;
                    $verifyStatus = 1; // Allowed
                    $verifyType = $i % 9 === 0 ? 3 : ($i % 5 === 0 ? 2 : 1);
                    $personType = 0;
                    $similarity = $faker->randomFloat(2, 88, 99.4);
                }

                AccessLog::withoutEvents(function () use (
                    $device, $personId, $customId, $personName, $verifyStatus,
                    $verifyType, $personType, $similarity, $capturedAt, $visitorId, $visitId, $faker
                ) {
                    AccessLog::create([
                        'device_id' => $device->device_id,
                        'person_id' => $personId,
                        'customize_id' => $customId,
                        'person_name' => $personName,
                        'verify_status' => $verifyStatus,
                        'verify_type' => $verifyType,
                        'person_type' => $personType,
                        'similarity' => $similarity,
                        'target_pos' => [$faker->numberBetween(150, 350), $faker->numberBetween(40, 120), $faker->numberBetween(500, 800), $faker->numberBetween(320, 500)],
                        'is_no_mask' => $faker->boolean(85) ? 1 : 0,
                        'captured_at' => $capturedAt,
                        'visitor_id' => $visitorId,
                        'visit_id' => $visitId,
                    ]);
                });
                $logsCreated++;
            }
            $this->command?->info("✓ Seeded {$logsCreated} access logs (total now: " . AccessLog::count() . ").");
        } else {
            $this->command?->info("• Access logs already populated ({$existingLogs} rows). Skipping.");
        }

        // =====================================================================
        // 7. Database Notifications (8 sample notifications for admin & HR)
        // =====================================================================
        if (DB::table('notifications')->count() === 0 && $admin) {
            $notifs = [
                ['user' => $admin, 'title' => 'Critical Area Intrusion Alert', 'message' => 'Restricted server vestibule triggered on IPC1026230.', 'level' => 'critical', 'category' => 'alert', 'action_url' => '#alerts', 'read' => false, 'mins_ago' => 18],
                ['user' => $admin, 'title' => 'Access Denied / Blacklisted Match', 'message' => 'Rafael Bautista was denied access on [IPC1026230].', 'level' => 'critical', 'category' => 'access', 'action_url' => '#logs', 'read' => false, 'mins_ago' => 28],
                ['user' => $admin, 'title' => 'Bulk Sync Campaign Processing', 'message' => 'Personnel sync batch (7/12 completed) is currently running.', 'level' => 'info', 'category' => 'campaign', 'action_url' => '#sync', 'read' => false, 'mins_ago' => 45],
                ['user' => $admin, 'title' => 'Device Reboot Command Failed', 'message' => 'RebootDevice timed out waiting for acknowledgment from IPC1026230.', 'level' => 'warning', 'category' => 'device', 'action_url' => '#devices', 'read' => false, 'mins_ago' => 120],
                ['user' => $admin, 'title' => 'New Leave Request Submitted', 'message' => 'Mateo Reyes requested Vacation Leave (2026-12-24 to 2026-12-26).', 'level' => 'info', 'category' => 'leave', 'action_url' => '#leave', 'read' => false, 'mins_ago' => 155],
                ['user' => $admin, 'title' => 'New Attendance Regularization', 'message' => 'Rachel PTI requested attendance regularization for 2026-12-18.', 'level' => 'info', 'category' => 'regularization', 'action_url' => '#attendance', 'read' => false, 'mins_ago' => 190],
                ['user' => $admin, 'title' => 'Visitor Checked In', 'message' => 'Guest visitor checked in and biometric access is provisioning.', 'level' => 'info', 'category' => 'visitor', 'action_url' => '#visitors', 'read' => true, 'mins_ago' => 260],
                ['user' => $admin, 'title' => 'Employee Status Changed: Suspended', 'message' => 'Rafael Bautista was marked suspended. Verify biometric camera access has been revoked.', 'level' => 'warning', 'category' => 'personnel', 'action_url' => '#employees', 'read' => true, 'mins_ago' => 360],
                ['user' => $hrUser ?? $admin, 'title' => 'Pending Regularization Requests', 'message' => '6 attendance regularization requests are awaiting HR review.', 'level' => 'warning', 'category' => 'regularization', 'action_url' => '#attendance', 'read' => false, 'mins_ago' => 25],
                ['user' => $hrUser ?? $admin, 'title' => 'Leave Requests Awaiting Approval', 'message' => 'Multiple leave applications need approval before payroll cutoff.', 'level' => 'info', 'category' => 'leave', 'action_url' => '#leave', 'read' => false, 'mins_ago' => 90],
                ['user' => $securityUser ?? $admin, 'title' => 'PPE Violation Detected', 'message' => 'Missing helmet alert recorded at logistics corridor.', 'level' => 'warning', 'category' => 'alert', 'action_url' => '#alerts', 'read' => false, 'mins_ago' => 35],
                ['user' => $securityUser ?? $admin, 'title' => 'Visitor Watchlist Check', 'message' => 'All active visitor badges verified for today.', 'level' => 'success', 'category' => 'visitor', 'action_url' => '#visitors', 'read' => true, 'mins_ago' => 240],
            ];

            foreach ($notifs as $n) {
                $ts = now()->subMinutes($n['mins_ago']);
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => 'App\\Notifications\\SystemNotification',
                    'notifiable_type' => User::class,
                    'notifiable_id' => $n['user']->id,
                    'data' => json_encode([
                        'title' => $n['title'],
                        'message' => $n['message'],
                        'level' => $n['level'],
                        'category' => $n['category'],
                        'action_url' => $n['action_url'],
                        'meta' => ['demo_seed' => true],
                    ]),
                    'read_at' => $n['read'] ? $ts->copy()->addMinutes(5) : null,
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ]);
            }
            $this->command?->info('✓ Seeded ' . count($notifs) . ' notifications.');
        } else {
            $this->command?->info('• Notifications already populated (' . DB::table('notifications')->count() . ' rows). Skipping.');
        }

        $this->command?->info('Complete System Demo Seeding Finished!');
    }
}
