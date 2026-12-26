<?php

namespace App\Console\Commands;

use App\Jobs\ProcessAttendancePunchJob;
use App\Models\AccessLog;
use App\Services\AttendanceProcessingService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BackfillAttendanceCommand extends Command
{
    protected $signature = 'attendance:backfill
                            {--from= : Start date (YYYY-MM-DD)}
                            {--to= : End date (YYYY-MM-DD)}
                            {--organization_id= : Limit backfill to a specific organization ID}';

    protected $description = 'Idempotently backfill attendance punches and daily attendance records from eligible access_logs';

    public function handle(AttendanceProcessingService $attendanceService): int
    {
        $from = $this->option('from')
            ? Carbon::parse((string) $this->option('from'))->startOfDay()
            : Carbon::today()->subDays(30)->startOfDay();
        $to = $this->option('to')
            ? Carbon::parse((string) $this->option('to'))->endOfDay()
            : Carbon::today()->endOfDay();
        $orgId = $this->option('organization_id') !== null && $this->option('organization_id') !== ''
            ? (int) $this->option('organization_id')
            : null;

        $query = AccessLog::query()
            ->with('device')
            ->where('verify_status', 1)
            ->where(function ($q) {
                $q->where('person_type', 0)->orWhereNull('person_type');
            })
            ->whereNull('visitor_id')
            ->whereNull('visit_id')
            ->where(function ($q) {
                $q->whereNull('customize_id')->orWhere('customize_id', '<', 900000);
            })
            ->whereBetween('captured_at', [$from, $to])
            ->whereHas('device', function ($q) use ($orgId) {
                $q->where('is_active', true)
                    ->where('device_role', '<>', 'visitor_kiosk');
                if ($orgId !== null) {
                    $q->where('organization_id', $orgId);
                }
            });

        $evaluated = 0;
        $processed = 0;

        $query->chunkById(200, function ($logs) use ($attendanceService, &$evaluated, &$processed) {
            foreach ($logs as $log) {
                $evaluated++;
                $hadPunch = \App\Models\AttendancePunch::where('access_log_id', $log->id)->exists();
                (new ProcessAttendancePunchJob($log))->handle($attendanceService);
                if (! $hadPunch && \App\Models\AttendancePunch::where('access_log_id', $log->id)->exists()) {
                    $processed++;
                }
            }
        });

        $this->info("Backfill complete. Evaluated {$evaluated} eligible access log(s); created {$processed} new attendance punch(es).");

        return self::SUCCESS;
    }
}
