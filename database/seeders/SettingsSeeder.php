<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // Attendance Group
            [
                'group' => 'attendance',
                'key' => 'attendance.auto_process',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Automatically pair camera verification punches into daily attendance records',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.late_grace_minutes',
                'value' => '15',
                'type' => 'integer',
                'description' => 'Global grace period in minutes before clock-in is flagged as Late',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.early_out_threshold_minutes',
                'value' => '15',
                'type' => 'integer',
                'description' => 'Threshold in minutes before shift end flagged as Early Out',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.overtime_threshold_minutes',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Minimum minutes worked beyond shift to count towards overtime',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.min_hours_full_day',
                'value' => '8.0',
                'type' => 'float',
                'description' => 'Minimum net work hours required for Full-Day Present status',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.half_day_threshold_hours',
                'value' => '4.0',
                'type' => 'float',
                'description' => 'Hours threshold below which a day is counted as Half-Day',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.weekend_days',
                'value' => json_encode([0, 6]),
                'type' => 'json',
                'description' => 'Designated weekend days (0 = Sunday, 6 = Saturday)',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.punch_debounce_minutes',
                'value' => '3',
                'type' => 'integer',
                'description' => 'Ignore duplicate clock punches within this time window',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.min_similarity_threshold',
                'value' => '75.00',
                'type' => 'float',
                'description' => 'Minimum facial recognition similarity percentage required for attendance punches',
                'is_public' => false,
            ],
            [
                'group' => 'attendance',
                'key' => 'attendance.min_turnaround_seconds',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Minimum elapsed seconds between distinct entry and exit camera scans',
                'is_public' => false,
            ],

            // Visitor Management Group
            [
                'group' => 'visitor',
                'key' => 'visitor.require_photo',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Mandatory visitor facial capture during check-in',
                'is_public' => false,
            ],
            [
                'group' => 'visitor',
                'key' => 'visitor.require_nda',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Require electronic NDA acknowledgment before badge issuance',
                'is_public' => false,
            ],
            [
                'group' => 'visitor',
                'key' => 'visitor.auto_checkout_time',
                'value' => '23:59:59',
                'type' => 'string',
                'description' => 'Time of day when un-checked-out visits are automatically closed',
                'is_public' => false,
            ],
            [
                'group' => 'visitor',
                'key' => 'visitor.max_visit_duration_hours',
                'value' => '8',
                'type' => 'integer',
                'description' => 'Maximum allowed stay duration for visitor passes',
                'is_public' => false,
            ],
            [
                'group' => 'visitor',
                'key' => 'visitor.enroll_face_to_camera',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Automatically sync visitor biometric template to edge cameras upon check-in',
                'is_public' => false,
            ],

            // Notification Group
            [
                'group' => 'notification',
                'key' => 'notification.email_enabled',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Enable outbound SMTP email notifications',
                'is_public' => false,
            ],
            [
                'group' => 'notification',
                'key' => 'notification.sms_enabled',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Enable SMS alert dispatch',
                'is_public' => false,
            ],
            [
                'group' => 'notification',
                'key' => 'notification.late_alert_enabled',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Dispatch push/in-app alert to employee upon late arrival',
                'is_public' => false,
            ],
            [
                'group' => 'notification',
                'key' => 'notification.stranger_alert_sound',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Play audible tone on browser monitor when stranger detected',
                'is_public' => true,
            ],

            // System Group
            [
                'group' => 'system',
                'key' => 'system.company_name',
                'value' => 'Intelligent AI Camera Hub',
                'type' => 'string',
                'description' => 'Organization/System Display Name',
                'is_public' => true,
            ],
            [
                'group' => 'system',
                'key' => 'system.timezone',
                'value' => 'Asia/Manila',
                'type' => 'string',
                'description' => 'Primary system operational timezone',
                'is_public' => true,
            ],
            [
                'group' => 'system',
                'key' => 'system.date_format',
                'value' => 'YYYY-MM-DD',
                'type' => 'string',
                'description' => 'Frontend date display format',
                'is_public' => true,
            ],
            [
                'group' => 'system',
                'key' => 'system.time_format',
                'value' => '24h',
                'type' => 'string',
                'description' => 'Frontend time display format (12h or 24h)',
                'is_public' => true,
            ],
            [
                'group' => 'auth',
                'key' => 'auth.allow_self_registration',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Allow new users to self-register on the login page',
                'is_public' => true,
            ],

            // Payroll Cycle & Cut-Off Group
            [
                'group' => 'payroll',
                'key' => 'payroll.cycle_type',
                'value' => 'bi-monthly',
                'type' => 'string',
                'description' => 'Default payroll cycle type (monthly or bi-monthly)',
                'is_public' => false,
            ],
            [
                'group' => 'payroll',
                'key' => 'payroll.cutoff_1_end_day',
                'value' => '15',
                'type' => 'integer',
                'description' => 'First bi-monthly cut-off end day (1 to 27)',
                'is_public' => false,
            ],
            [
                'group' => 'payroll',
                'key' => 'payroll.cutoff_2_end_day',
                'value' => '31',
                'type' => 'integer',
                'description' => 'Second bi-monthly cut-off end day (D1+1 to 31; 31 auto-clamps to month end)',
                'is_public' => false,
            ],
            [
                'group' => 'payroll',
                'key' => 'payroll.tax_regime',
                'value' => 'PH_TRAIN_2023',
                'type' => 'string',
                'description' => 'Default withholding tax regime identifier',
                'is_public' => false,
            ],
            [
                'group' => 'payroll',
                'key' => 'payroll.working_days_per_year',
                'value' => '261',
                'type' => 'integer',
                'description' => 'Annual working days factor for monthly-to-daily rate conversion',
                'is_public' => false,
            ],
            [
                'group' => 'payroll',
                'key' => 'payroll.standard_hours_per_day',
                'value' => '8.0',
                'type' => 'float',
                'description' => 'Standard paid hours per regular workday',
                'is_public' => false,
            ],

            // Data Retention & Privacy Group
            [
                'group' => 'retention',
                'key' => 'retention.stranger_snaps_days',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Number of days to retain stranger capture snapshots and associated face images (0 disables pruning)',
                'is_public' => false,
            ],
            [
                'group' => 'retention',
                'key' => 'retention.access_logs_days',
                'value' => '365',
                'type' => 'integer',
                'description' => 'Number of days to retain biometric verification access logs and snapshot media (0 disables pruning)',
                'is_public' => false,
            ],
            [
                'group' => 'retention',
                'key' => 'retention.device_commands_days',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Number of days to retain edge camera downlink command history (0 disables pruning)',
                'is_public' => false,
            ],
            [
                'group' => 'retention',
                'key' => 'retention.sync_tasks_days',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Number of days to retain personnel synchronization outbox tasks (0 disables pruning)',
                'is_public' => false,
            ],
            [
                'group' => 'retention',
                'key' => 'retention.audit_logs_days',
                'value' => '365',
                'type' => 'integer',
                'description' => 'Number of days to retain system audit trail entries (0 disables pruning)',
                'is_public' => false,
            ],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['organization_id' => null, 'key' => $setting['key']],
                $setting
            );
        }
    }
}
