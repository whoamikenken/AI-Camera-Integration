<?php

namespace Tests\Feature;

use App\Jobs\BulkPersonnelSyncJob;
use App\Jobs\DailyAttendanceFinalizerJob;
use App\Jobs\SyncPersonnelJob;
use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PayrollGroup;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AttendanceProcessingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase8WorkforcePerfTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->org = Organization::create([
            'name' => 'Phase 8 Workforce Org',
            'code' => 'P8-WF',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'organization_id' => $this->org->id,
        ]);

        $adminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrator', 'organization_id' => $this->org->id, 'is_active' => true]
        );
        $this->adminUser->roles()->sync([$adminRole->id]);

        Sanctum::actingAs($this->adminUser, ['*']);
    }

    /**
     * Helper to assert no schema introspection queries (Schema::hasTable/hasColumn) were executed.
     *
     * @param  array<int, array<string, mixed>>  $queries
     */
    private function assertNoSchemaIntrospectionQueries(array $queries, string $context): void
    {
        foreach ($queries as $q) {
            $sql = strtolower($q['query']);
            $this->assertStringNotContainsString('sqlite_master', $sql, "{$context}: must not run Schema::hasTable/hasColumn (sqlite_master)");
            $this->assertStringNotContainsString('pragma_table', $sql, "{$context}: must not run PRAGMA table inspection");
            $this->assertStringNotContainsString('information_schema', $sql, "{$context}: must not query information_schema");
        }
    }

    /**
     * Helper to assert no non-SARGable whereDate()/whereYear() wrappers (strftime / ::date / extract) were executed.
     *
     * @param  array<int, array<string, mixed>>  $queries
     */
    private function assertNoNonSargableDateWrappers(array $queries, string $context): void
    {
        foreach ($queries as $q) {
            $sql = strtolower($q['query']);
            $this->assertStringNotContainsString('strftime(', $sql, "{$context}: must not use non-SARGable strftime() from whereDate/whereYear (SQL: {$q['query']})");
            $this->assertStringNotContainsString('::date', $sql, "{$context}: must not cast column via ::date (SQL: {$q['query']})");
        }
    }

    /**
     * Task 8.1: EmployeeController::export() and ReportController::export() use lazy(250)
     * with column-constrained eager loading instead of cursor() N+1 storms.
     */
    public function test_task_8_1_streaming_exports_preserve_eager_loading_and_constrain_columns(): void
    {
        Queue::fake([SyncPersonnelJob::class]);

        $dept = Department::create([
            'organization_id' => $this->org->id,
            'name' => 'Platform Engineering',
            'code' => 'PLAT-ENG',
        ]);
        $desig = Designation::create([
            'organization_id' => $this->org->id,
            'name' => 'Senior Engineer',
            'code' => 'SR-ENG',
        ]);
        $loc = Location::create([
            'organization_id' => $this->org->id,
            'name' => 'HQ Tower',
            'code' => 'HQ-1',
        ]);
        $shift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Day Shift',
            'code' => 'DAY-81',
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'is_active' => true,
        ]);

        $employees = [];
        for ($i = 1; $i <= 15; $i++) {
            $emp = Employee::create([
                'organization_id' => $this->org->id,
                'department_id' => $dept->id,
                'designation_id' => $desig->id,
                'location_id' => $loc->id,
                'shift_id' => $shift->id,
                'employee_code' => sprintf('EMP-81-%03d', $i),
                'first_name' => "Worker{$i}",
                'last_name' => 'Batch',
                'work_email' => "worker{$i}.81@example.com",
                'employment_status' => 'active',
            ]);
            $employees[] = $emp;

            AttendanceRecord::create([
                'employee_id' => $emp->id,
                'shift_id' => $shift->id,
                'date' => '2026-10-15',
                'status' => 'present',
                'total_work_hours' => 8.0,
                'overtime_hours' => 0.5,
            ]);

            $visitor = Visitor::create([
                'organization_id' => $this->org->id,
                'first_name' => "Guest{$i}",
                'last_name' => 'Visitor',
                'company' => "AcmeCorp{$i}",
                'photo_base64' => 'HUGE_PHOTO_PAYLOAD_MUST_NOT_BE_SELECTED',
            ]);

            Visit::create([
                'visitor_id' => $visitor->id,
                'host_employee_id' => $emp->id,
                'purpose' => "Meeting {$i}",
                'status' => 'checked_in',
                'check_in_time' => now(),
                'badge_number' => sprintf('B-%03d', $i),
            ]);
        }

        // 1. Employee CSV export (with cursor(), 15 rows * 4 relations = 60+ queries; with lazy(250), <= 10 queries)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $empCsvResp = $this->get('/api/employees/export?format=csv');
        $empCsvResp->assertOk();
        $empCsvContent = $empCsvResp->streamedContent();
        $empCsvQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('EMP-81-001', $empCsvContent);
        $this->assertStringContainsString('EMP-81-015', $empCsvContent);
        $this->assertStringContainsString('Platform Engineering', $empCsvContent);
        $this->assertStringContainsString('Senior Engineer', $empCsvContent);
        $this->assertStringContainsString('HQ Tower', $empCsvContent);
        $this->assertStringContainsString('Day Shift', $empCsvContent);
        $this->assertLessThanOrEqual(
            12,
            count($empCsvQueries),
            'Employee CSV export must use lazy(250) eager loading, not cursor() N+1 (got '.count($empCsvQueries).' queries)'
        );

        // 2. Employee JSON export
        DB::flushQueryLog();
        DB::enableQueryLog();
        $empJsonResp = $this->get('/api/employees/export?format=json');
        $empJsonResp->assertOk();
        $empJsonDecoded = json_decode($empJsonResp->streamedContent(), true);
        $empJsonQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertIsArray($empJsonDecoded);
        $this->assertCount(15, $empJsonDecoded['data'] ?? []);
        $this->assertLessThanOrEqual(
            12,
            count($empJsonQueries),
            'Employee JSON export must use lazy(250) eager loading (got '.count($empJsonQueries).' queries)'
        );

        // 3. Report attendance CSV export (with cursor(), 15 * 2 = 30+ queries; with lazy(250), <= 10 queries)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $attCsvResp = $this->get('/api/reports/export?type=attendance&format=csv&date=2026-10-15');
        $attCsvResp->assertOk();
        $attCsvContent = $attCsvResp->streamedContent();
        $attCsvQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('EMP-81-001', $attCsvContent);
        $this->assertStringContainsString('EMP-81-015', $attCsvContent);
        $this->assertStringContainsString('Platform Engineering', $attCsvContent);
        $this->assertNoNonSargableDateWrappers($attCsvQueries, 'ReportController::export(attendance)');
        $this->assertLessThanOrEqual(
            10,
            count($attCsvQueries),
            'Attendance report CSV export must use lazy(250) eager loading (got '.count($attCsvQueries).' queries)'
        );

        // 4. Report visitors CSV export (must use lazy(250) AND exclude photo_base64)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $visCsvResp = $this->get('/api/reports/export?type=visitors&format=csv');
        $visCsvResp->assertOk();
        $visCsvContent = $visCsvResp->streamedContent();
        $visCsvQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('Guest1 Visitor', $visCsvContent);
        $this->assertStringContainsString('Guest15 Visitor', $visCsvContent);
        $this->assertStringContainsString('Worker1 Batch', $visCsvContent);
        $this->assertLessThanOrEqual(
            10,
            count($visCsvQueries),
            'Visitors report CSV export must use lazy(250) eager loading (got '.count($visCsvQueries).' queries)'
        );

        $visitorSelects = array_filter($visCsvQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "visitors"'));
        $this->assertNotEmpty($visitorSelects);
        foreach ($visitorSelects as $vq) {
            $this->assertStringNotContainsString('photo_base64', strtolower($vq['query']));
            $this->assertStringNotContainsString('select * from "visitors"', strtolower($vq['query']));
        }
    }

    /**
     * Task 8.2 & 8.5: DailyAttendanceFinalizerJob preloads FINALIZED/PAID payroll runs & compensation groups once,
     * evaluates date locks in O(1) memory, avoids Schema::hasTable/hasColumn, and uses SARGable date predicates.
     */
    public function test_task_8_2_and_8_5_finalizer_eliminates_n_plus_1_and_uses_sargable_queries(): void
    {
        $shift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Standard Shift',
            'code' => 'STD-82',
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'is_active' => true,
        ]);

        $policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Default Policy',
            'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
            'is_default' => true,
        ]);

        $groupLocked = PayrollGroup::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $policy->id,
            'name' => 'Locked Executive Group',
            'code' => 'GRP-LOCKED',
            'is_active' => true,
        ]);

        $groupOpen = PayrollGroup::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $policy->id,
            'name' => 'Open Operations Group',
            'code' => 'GRP-OPEN',
            'is_active' => true,
        ]);

        // Group A is locked by a FINALIZED payroll run covering 2026-10-15
        PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $policy->id,
            'payroll_group_id' => $groupLocked->id,
            'run_code' => 'PR-2026-10-LOCKED',
            'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
            'period_year' => 2026,
            'period_month' => 10,
            'cutoff_sequence' => 0,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'status' => PayrollRun::STATUS_FINALIZED,
        ]);

        $leaveType = LeaveType::create([
            'organization_id' => $this->org->id,
            'name' => 'Annual Leave',
            'code' => 'AL-82',
            'max_days_per_year' => 15,
            'is_paid' => true,
        ]);

        $lockedEmployees = [];
        $openEmployees = [];

        // 10 employees in locked group, 15 employees in open group (25 total)
        for ($i = 1; $i <= 25; $i++) {
            $isLocked = $i <= 10;
            $emp = Employee::create([
                'organization_id' => $this->org->id,
                'shift_id' => $shift->id,
                'employee_code' => sprintf('EMP-82-%03d', $i),
                'first_name' => "Fin{$i}",
                'last_name' => 'Test',
                'employment_status' => 'active',
                'date_of_joining' => '2026-10-15', // boundary date check for SQLite & PgSQL
            ]);

            EmployeeCompensationProfile::create([
                'employee_id' => $emp->id,
                'payroll_group_id' => $isLocked ? $groupLocked->id : $groupOpen->id,
                'pay_basis' => 'monthly',
                'base_rate' => 30000,
                'effective_from' => '2026-10-01',
                'is_active' => true,
            ]);

            EmployeeShiftAssignment::create([
                'employee_id' => $emp->id,
                'shift_id' => $shift->id,
                'effective_from' => '2026-10-15', // boundary date check
                'assigned_days' => [1, 2, 3, 4, 5],
            ]);

            if ($isLocked) {
                $lockedEmployees[] = $emp;
            } else {
                $openEmployees[] = $emp;
            }
        }

        // Put first open employee on approved leave starting & ending on 2026-10-15 (boundary check)
        $leaveEmp = $openEmployees[0];
        LeaveRequest::create([
            'employee_id' => $leaveEmp->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2026-10-15',
            'end_date' => '2026-10-15',
            'total_days' => 1,
            'status' => 'approved',
        ]);

        // Warm holidays & shifts caches or let job load them once
        DB::flushQueryLog();
        DB::enableQueryLog();

        $job = new DailyAttendanceFinalizerJob('2026-10-15');
        $job->handle(app(AttendanceProcessingService::class));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 1. Verify NO schema metadata queries and NO non-SARGable strftime/::date expressions
        $this->assertNoSchemaIntrospectionQueries($queries, 'DailyAttendanceFinalizerJob');
        $this->assertNoNonSargableDateWrappers($queries, 'DailyAttendanceFinalizerJob');

        // 2. Verify O(1) query count (before Task 8.2, 25 employees executed 5*25 = 125+ queries;
        // with Bus::batch() job_batches tracking + finally() summary notification on sync queue, still strictly O(1) <= 30 queries!)
        $this->assertLessThanOrEqual(
            30,
            count($queries),
            'DailyAttendanceFinalizerJob must run in O(1) queries per chunk (got '.count($queries).' queries)'
        );

        // 3. Verify locked group employees were NOT mutated
        foreach ($lockedEmployees as $lockedEmp) {
            $this->assertDatabaseMissing('attendance_records', [
                'employee_id' => $lockedEmp->id,
                'date' => '2026-10-15',
            ]);
        }

        // 4. Verify open group employees WERE finalized properly (including boundary-date leave)
        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $leaveEmp->id,
            'date' => '2026-10-15',
            'status' => 'on_leave',
        ]);

        foreach (array_slice($openEmployees, 1) as $openEmp) {
            $this->assertDatabaseHas('attendance_records', [
                'employee_id' => $openEmp->id,
                'date' => '2026-10-15',
                'status' => 'absent',
            ]);
        }
    }

    /**
     * Task 8.2: AttendanceProcessingService::resolveEmployeePolicy() caches in Redis/memory
     * and invalidates cleanly on policy/profile mutations; single-employee isDateLockedForEmployee()
     * avoids Schema::hasTable() and skips compensation profile lookup when no locked runs overlap.
     */
    public function test_task_8_2_resolve_employee_policy_caching_and_invalidation(): void
    {
        $defaultPolicy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Org Default Policy',
            'cycle_type' => PayrollPolicy::CYCLE_BIMONTHLY,
            'overtime_approval_mode' => 'pre_approved_only',
            'is_default' => true,
        ]);

        $groupPolicy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Ops Group Policy',
            'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
            'overtime_approval_mode' => 'auto',
            'is_default' => false,
        ]);

        $group = PayrollGroup::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $groupPolicy->id,
            'name' => 'Ops Group',
            'code' => 'OPS-POL',
            'is_active' => true,
        ]);

        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'employee_code' => 'EMP-POL-01',
            'first_name' => 'Policy',
            'last_name' => 'Cached',
            'employment_status' => 'active',
        ]);

        /** @var AttendanceProcessingService $service */
        $service = app(AttendanceProcessingService::class);

        // 1. First call resolves org default policy and populates cache
        $resolved1 = $service->resolveEmployeePolicy($emp, '2026-10-15');
        $this->assertNotNull($resolved1);
        $this->assertEquals($defaultPolicy->id, $resolved1->id);
        $this->assertEquals('pre_approved_only', $resolved1->overtime_approval_mode);

        // 2. Second call must hit cache with 0 SQL queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resolved2 = $service->resolveEmployeePolicy($emp, '2026-10-15');
        $cachedQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $cachedQueries, 'Second resolveEmployeePolicy() call must hit cache with 0 SQL queries');
        $this->assertEquals($defaultPolicy->id, $resolved2?->id);

        // 3. Updating policy automatically invalidates cache via version increment
        $defaultPolicy->update(['overtime_approval_mode' => 'auto']);
        $resolvedAfterPolicyUpdate = $service->resolveEmployeePolicy($emp, '2026-10-15');
        $this->assertEquals('auto', $resolvedAfterPolicyUpdate?->overtime_approval_mode);

        // 4. Creating compensation profile linked to groupPolicy invalidates employee policy cache
        EmployeeCompensationProfile::create([
            'employee_id' => $emp->id,
            'payroll_group_id' => $group->id,
            'pay_basis' => 'monthly',
            'base_rate' => 45000,
            'effective_from' => '2026-10-01',
            'is_active' => true,
        ]);

        $resolvedGroupPolicy = $service->resolveEmployeePolicy($emp, '2026-10-15');
        $this->assertEquals($groupPolicy->id, $resolvedGroupPolicy?->id);

        // 5. Verify single-employee isDateLockedForEmployee() runs 0 Schema checks, 0 strftime,
        // and skips employee_compensation_profiles when no FINALIZED/PAID runs overlap
        DB::flushQueryLog();
        DB::enableQueryLog();
        $lockedRun = $service->isDateLockedForEmployee($emp, '2026-10-15');
        $lockQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNull($lockedRun);
        $this->assertNoSchemaIntrospectionQueries($lockQueries, 'isDateLockedForEmployee');
        $this->assertNoNonSargableDateWrappers($lockQueries, 'isDateLockedForEmployee');

        $compQueries = array_filter($lockQueries, fn ($q) => str_contains(strtolower($q['query']), 'employee_compensation_profiles'));
        $this->assertCount(0, $compQueries, 'isDateLockedForEmployee() must skip employee_compensation_profiles when no finalized/paid runs overlap');
    }

    /**
     * Task 8.5: AttendanceController::daily() and ReportController::dailyAttendance() use SARGable date predicates.
     */
    public function test_task_8_5_attendance_and_report_daily_endpoints_are_sargable(): void
    {
        $shift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Morning Shift',
            'code' => 'AM-85',
            'shift_start' => '08:00:00',
            'shift_end' => '17:00:00',
            'is_active' => true,
        ]);

        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'shift_id' => $shift->id,
            'employee_code' => 'EMP-85-01',
            'first_name' => 'Sargable',
            'last_name' => 'User',
            'employment_status' => 'active',
        ]);

        AttendanceRecord::create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'date' => '2026-10-15',
            'status' => 'late',
            'is_late' => true,
            'late_minutes' => 12,
            'total_work_hours' => 7.8,
        ]);

        // 1. /api/attendance/daily
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dailyResp = $this->getJson('/api/attendance/daily?date=2026-10-15');
        $dailyQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $dailyResp->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.present', 1)
            ->assertJsonPath('summary.late', 1);
        $this->assertNoNonSargableDateWrappers($dailyQueries, 'AttendanceController::daily');

        // Unparseable date safely returns empty 200
        $badDaily = $this->getJson('/api/attendance/daily?date=not-a-date');
        $badDaily->assertOk()->assertJsonPath('summary.total', 0);

        // 2. /api/reports/attendance/daily
        DB::flushQueryLog();
        DB::enableQueryLog();
        $reportResp = $this->getJson('/api/reports/attendance/daily?date=2026-10-15');
        $reportQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $reportResp->assertOk()
            ->assertJsonPath('summary.present', 1)
            ->assertJsonPath('summary.late', 1);
        $this->assertNoNonSargableDateWrappers($reportQueries, 'ReportController::dailyAttendance');
    }

    /**
     * Task 8.11: EmployeeController::import() pre-fetches employee_codes, chunks DB transactions,
     * suppresses per-row PersonnelObserver sync storms, and dispatches one BulkPersonnelSyncJob after commit.
     */
    public function test_task_8_11_employee_csv_import_batches_and_dispatches_single_bulk_sync_job(): void
    {
        Queue::fake([SyncPersonnelJob::class, BulkPersonnelSyncJob::class]);

        // Existing employee WITH linked personnel
        $existingPersonnel = Personnel::create([
            'customize_id' => 5001,
            'name' => 'Existing One',
            'person_type' => 0,
        ]);
        Employee::create([
            'organization_id' => $this->org->id,
            'personnel_id' => $existingPersonnel->id,
            'employee_code' => 'EMP-IMP-EX1',
            'first_name' => 'Existing',
            'last_name' => 'One',
            'work_email' => 'ex1@example.com',
            'employment_status' => 'active',
        ]);

        // Existing employee WITHOUT linked personnel
        Employee::create([
            'organization_id' => $this->org->id,
            'personnel_id' => null,
            'employee_code' => 'EMP-IMP-EX2',
            'first_name' => 'Existing',
            'last_name' => 'Two',
            'work_email' => 'ex2@example.com',
            'employment_status' => 'active',
        ]);

        // Reset fake queue after setup Personnel::create
        Queue::fake([SyncPersonnelJob::class, BulkPersonnelSyncJob::class]);

        $lines = ['Employee Code,First Name,Last Name,Work Email,Phone'];
        $lines[] = 'EMP-IMP-EX1,UpdatedExisting,One,ex1@example.com,+639170000001';
        $lines[] = 'EMP-IMP-EX2,UpdatedExisting,Two,ex2@example.com,+639170000002';
        for ($i = 1; $i <= 18; $i++) {
            $lines[] = sprintf('EMP-IMP-NEW-%02d,Bulk%d,User,bulk%d@example.com,+639170001%03d', $i, $i, $i, $i);
        }

        $file = UploadedFile::fake()->createWithContent('bulk_employees.csv', implode("\n", $lines));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = $this->postJson('/api/employees/import', ['file' => $file]);
        $importQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $resp->assertOk()
            ->assertJsonPath('imported_count', 20);

        // 1. ZERO per-row SyncPersonnelJob dispatches (observer storm suppressed)
        Queue::assertNotPushed(SyncPersonnelJob::class);

        // 2. Exactly ONE BulkPersonnelSyncJob dispatched after commit covering all 20 personnel records
        Queue::assertPushed(BulkPersonnelSyncJob::class, 1);
        Queue::assertPushed(BulkPersonnelSyncJob::class, function (BulkPersonnelSyncJob $job) {
            return $job->action === 'sync' && count($job->personnelIds) === 20;
        });

        // 3. Verify pre-fetch used WHERE employee_code IN (...) rather than per-row WHERE employee_code = ?
        $perRowCodeLookups = array_filter($importQueries, function ($q) {
            $sql = strtolower($q['query']);

            return str_contains($sql, 'from "employees"') && str_contains($sql, '"employee_code" = ?');
        });
        $this->assertCount(0, $perRowCodeLookups, 'EmployeeController::import() must pre-fetch employee_codes in batch, not per-row');

        // 4. Verify all 20 employees and linked personnel records are persisted cleanly
        $this->assertEquals(20, Employee::count());
        $this->assertEquals(20, Employee::whereNotNull('personnel_id')->count());
        $this->assertDatabaseHas('personnel', [
            'id' => $existingPersonnel->id,
            'name' => 'UpdatedExisting One',
        ]);

        // 5. Verify cross-tenant pre-flight check rejects with 403 without committing any rows or dispatching sync jobs
        $otherOrg = Organization::create([
            'name' => 'Other Org',
            'code' => 'OTHER-811',
            'is_active' => true,
        ]);
        $hrRole = Role::firstOrCreate(
            ['slug' => 'hr-manager'],
            ['name' => 'HR Manager', 'organization_id' => $otherOrg->id, 'is_active' => true]
        );
        $otherOrgAdmin = User::factory()->create(['organization_id' => $otherOrg->id]);
        $otherOrgAdmin->roles()->sync([$hrRole->id]);
        Sanctum::actingAs($otherOrgAdmin, ['*']);

        Queue::fake([SyncPersonnelJob::class, BulkPersonnelSyncJob::class]);
        $crossTenantCsv = implode("\n", [
            'Employee Code,First Name,Last Name,Work Email',
            'EMP-CROSS-NEW-1,ShouldNot,Persist,crossnew@example.com',
            'EMP-IMP-EX1,Hijack,Attempt,ex1@example.com',
        ]);
        $crossResp = $this->postJson('/api/employees/import', [
            'file' => UploadedFile::fake()->createWithContent('cross.csv', $crossTenantCsv),
        ]);
        $crossResp->assertStatus(403);
        $this->assertDatabaseMissing('employees', ['employee_code' => 'EMP-CROSS-NEW-1']);
        Queue::assertNotPushed(BulkPersonnelSyncJob::class);
    }

    /**
     * Task 8.13: EmployeeController::attendanceSummary() removes hot-path Schema::hasTable() checks.
     */
    public function test_task_8_13_employee_attendance_summary_removes_schema_has_table_checks(): void
    {
        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'employee_code' => 'EMP-813-01',
            'first_name' => 'Schema',
            'last_name' => 'Free',
            'employment_status' => 'active',
        ]);

        AttendanceRecord::create([
            'employee_id' => $emp->id,
            'date' => '2026-10-15',
            'status' => 'present',
            'total_work_hours' => 8.5,
            'overtime_hours' => 0.5,
        ]);

        AttendancePunch::create([
            'employee_id' => $emp->id,
            'punch_time' => Carbon::parse('2026-10-15 08:30:00'),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = $this->getJson("/api/employees/{$emp->id}/attendance-summary?from=2026-10-01&to=2026-10-31");
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $resp->assertOk()
            ->assertJsonPath('present_days', 1)
            ->assertJsonPath('total_work_hours', 8.5)
            ->assertJsonPath('total_overtime_hours', 0.5);

        $this->assertCount(1, $resp->json('recent_punches'));
        $this->assertNoSchemaIntrospectionQueries($queries, 'EmployeeController::attendanceSummary');
    }
}
