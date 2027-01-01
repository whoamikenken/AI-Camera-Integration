<?php

namespace Database\Seeders;

use App\Models\AccessLog;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Shift;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PlaywrightDevSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['testing', 'local'])) {
            throw new RuntimeException(
                'PlaywrightDevSeeder is restricted to testing/local environments.'
            );
        }

        $this->call(DatabaseSeeder::class);

        $org = Organization::first();
        $department = Department::first();
        $designation = Designation::first();
        $shift = Shift::first();

        // Store a tiny deterministic valid 96x96 JPEG on the biometrics disk for signed media tests
        $jpegBinary = base64_decode(
            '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'
        );
        $sampleMediaPath = 'e2e/sample-face.jpg';
        Storage::disk('biometrics')->put($sampleMediaPath, $jpegBinary);

        // Deterministic Device (FakeCameraGateway target)
        $device = Device::updateOrCreate(
            ['device_id' => 'CAM-E2E-001'],
            [
                'name' => 'E2E Main Entrance Camera',
                'ip_address' => '192.0.2.10',
                'port' => 80,
                'username' => 'admin',
                'password' => 'e2e-pass',
                'scheme' => 'http',
                'device_type' => 0,
                'mqtt_topic' => 'mqtt/face/CAM-E2E-001',
                'organization_id' => $org?->id,
                'is_active' => true,
                'last_heartbeat_at' => now(),
            ]
        );

        // Deterministic Personnel records
        $person1 = Personnel::updateOrCreate(
            ['customize_id' => 880001],
            [
                'name' => 'John Employee',
                'person_type' => 0,
                'gender' => 0,
                'id_card' => 'E2E-ID-880001',
                'tel_num' => '+639170000001',
                'photo_path' => $sampleMediaPath,
            ]
        );

        Personnel::updateOrCreate(
            ['customize_id' => 880002],
            [
                'name' => 'Jane QA Whitelist',
                'person_type' => 0,
                'gender' => 1,
                'id_card' => 'E2E-ID-880002',
                'tel_num' => '+639170000002',
                'photo_path' => $sampleMediaPath,
            ]
        );

        // Link active Employee + Shift + LeaveBalances to employee@camera.hub
        $employeeUser = User::where('email', 'employee@camera.hub')->first();
        if ($employeeUser) {
            if ($org && ! $employeeUser->organization_id) {
                $employeeUser->forceFill(['organization_id' => $org->id])->save();
            }

            $employee = Employee::updateOrCreate(
                ['user_id' => $employeeUser->id],
                [
                    'employee_code' => 'EMP-E2E-001',
                    'personnel_id' => $person1->id,
                    'organization_id' => $org?->id,
                    'department_id' => $department?->id,
                    'designation_id' => $designation?->id,
                    'shift_id' => $shift?->id,
                    'first_name' => 'John',
                    'last_name' => 'Employee',
                    'employment_type' => 'full_time',
                    'employment_status' => 'active',
                    'date_of_joining' => now()->subYear()->toDateString(),
                ]
            );

            $leaveTypes = LeaveType::all();
            if ($leaveTypes->isEmpty()) {
                $leaveTypes = collect([
                    LeaveType::firstOrCreate(
                        ['code' => 'VL'],
                        [
                            'organization_id' => $org?->id,
                            'name' => 'Vacation Leave',
                            'max_days_per_year' => 15,
                            'is_paid' => true,
                            'is_active' => true,
                        ]
                    ),
                ]);
            }

            foreach ($leaveTypes as $leaveType) {
                LeaveBalance::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'leave_type_id' => $leaveType->id,
                        'year' => (int) now()->year,
                    ],
                    [
                        'allocated' => $leaveType->max_days_per_year ?? 15,
                        'used' => 0,
                        'pending' => 0,
                        'carried_over' => 0,
                    ]
                );
            }
        }

        // Seed 1 AccessLog with signed biometrics media
        if (! AccessLog::where('device_id', $device->device_id)->where('customize_id', 880001)->exists()) {
            AccessLog::create([
                'device_id' => $device->device_id,
                'organization_id' => $org?->id,
                'person_id' => $person1->id,
                'customize_id' => $person1->customize_id,
                'person_name' => $person1->name,
                'verify_status' => 1,
                'verify_type' => 1,
                'person_type' => 0,
                'similarity' => 98.45,
                'snap_pic_url' => $sampleMediaPath,
                'scene_pic_url' => $sampleMediaPath,
                'captured_at' => now()->subMinutes(5),
            ]);
        }

        // Seed 1 StrangerSnap with signed biometrics media
        if (! StrangerSnap::where('device_id', $device->device_id)->exists()) {
            StrangerSnap::create([
                'device_id' => $device->device_id,
                'organization_id' => $org?->id,
                'snap_pic_url' => $sampleMediaPath,
                'scene_pic_url' => $sampleMediaPath,
                'captured_at' => now()->subMinutes(4),
            ]);
        }

        // Seed 1 DeviceAlert
        if (! DeviceAlert::where('device_id', $device->device_id)->exists()) {
            DeviceAlert::create([
                'device_id' => $device->device_id,
                'alert_type' => 'STRANGER_DETECTED',
                'operator' => 'StrSnapPush',
                'severity' => 'medium',
                'title' => 'E2E Stranger Detected',
                'description' => 'E2E seeded stranger detection alert',
                'status' => 'open',
                'captured_at' => now()->subMinutes(3),
            ]);
        }

        // Seed 1 SyncTask
        if (! SyncTask::where('device_id', $device->device_id)->where('personnel_id', $person1->id)->exists()) {
            SyncTask::create([
                'device_id' => $device->device_id,
                'personnel_id' => $person1->id,
                'action' => 'ADD',
                'status' => 'COMPLETED',
                'attempts' => 1,
            ]);
        }
    }
}
