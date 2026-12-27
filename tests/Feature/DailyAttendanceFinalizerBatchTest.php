<?php

namespace Tests\Feature;

use App\Jobs\DailyAttendanceFinalizerJob;
use App\Jobs\FinalizeAttendanceChunkJob;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessingService;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyAttendanceFinalizerBatchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private Shift $shiftA;

    private Shift $shiftB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::create([
            'name' => 'Alpha Corp',
            'code' => 'ALPHA',
            'is_active' => true,
        ]);

        $this->orgB = Organization::create([
            'name' => 'Beta Corp',
            'code' => 'BETA',
            'is_active' => true,
        ]);

        $this->shiftA = Shift::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Day Shift',
            'code' => 'ALPHA-DAY',
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'is_active' => true,
        ]);

        $this->shiftB = Shift::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Beta Day Shift',
            'code' => 'BETA-DAY',
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'is_active' => true,
        ]);
    }

    public function test_daily_attendance_finalizer_dispatches_per_org_batches_with_allow_failures_and_250_chunks(): void
    {
        Bus::fake();

        // Create 260 active employees in Org A (should split into 2 chunks: 250 + 10)
        $now = now();
        $orgARows = [];
        for ($i = 1; $i <= 260; $i++) {
            $orgARows[] = [
                'organization_id' => $this->orgA->id,
                'shift_id' => $this->shiftA->id,
                'employee_code' => sprintf('EMP-A-%04d', $i),
                'first_name' => "Alpha{$i}",
                'last_name' => 'Worker',
                'employment_status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        Employee::insert($orgARows);

        // Create 5 active employees in Org B (should produce 1 chunk of 5)
        for ($i = 1; $i <= 5; $i++) {
            Employee::create([
                'organization_id' => $this->orgB->id,
                'shift_id' => $this->shiftB->id,
                'employee_code' => sprintf('EMP-B-%04d', $i),
                'first_name' => "Beta{$i}",
                'last_name' => 'Worker',
                'employment_status' => 'active',
            ]);
        }

        $job = new DailyAttendanceFinalizerJob('2026-10-15');
        $job->handle(app(AttendanceProcessingService::class));

        Bus::assertBatchCount(2);

        Bus::assertBatched(function (PendingBatch $batch): bool {
            if ($batch->name !== "daily-attendance-finalizer:2026-10-15:org-{$this->orgA->id}") {
                return false;
            }

            if (! $batch->allowsFailures()) {
                return false;
            }

            if (empty($batch->finallyCallbacks())) {
                return false;
            }

            if ($batch->jobs->count() !== 2) {
                return false;
            }

            $first = $batch->jobs->get(0);
            $second = $batch->jobs->get(1);

            return $first instanceof FinalizeAttendanceChunkJob
                && $second instanceof FinalizeAttendanceChunkJob
                && count($first->employeeIds) === 250
                && count($second->employeeIds) === 10
                && $first->organizationId === $this->orgA->id
                && $second->organizationId === $this->orgA->id;
        });

        Bus::assertBatched(function (PendingBatch $batch): bool {
            if ($batch->name !== "daily-attendance-finalizer:2026-10-15:org-{$this->orgB->id}") {
                return false;
            }

            if (! $batch->allowsFailures() || empty($batch->finallyCallbacks())) {
                return false;
            }

            if ($batch->jobs->count() !== 1) {
                return false;
            }

            $chunk = $batch->jobs->first();

            return $chunk instanceof FinalizeAttendanceChunkJob
                && count($chunk->employeeIds) === 5
                && $chunk->organizationId === $this->orgB->id;
        });
    }

    public function test_finalize_attendance_chunk_job_processes_standalone_chunk(): void
    {
        $emp1 = Employee::create([
            'organization_id' => $this->orgA->id,
            'shift_id' => $this->shiftA->id,
            'employee_code' => 'CHUNK-001',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'employment_status' => 'active',
        ]);

        $emp2 = Employee::create([
            'organization_id' => $this->orgA->id,
            'shift_id' => $this->shiftA->id,
            'employee_code' => 'CHUNK-002',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'employment_status' => 'active',
        ]);

        $chunkJob = new FinalizeAttendanceChunkJob('2026-10-15', [$emp1->id, $emp2->id], $this->orgA->id);
        $chunkJob->handle(app(AttendanceProcessingService::class));

        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $emp1->id,
            'date' => '2026-10-15',
            'status' => 'absent',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $emp2->id,
            'date' => '2026-10-15',
            'status' => 'absent',
        ]);
    }

    public function test_synchronous_batch_execution_records_summary_notification(): void
    {
        $adminRole = Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Administrator']
        );

        $admin = User::factory()->create();
        $admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $emp = Employee::create([
            'organization_id' => $this->orgA->id,
            'shift_id' => $this->shiftA->id,
            'employee_code' => 'SYNC-001',
            'first_name' => 'Sync',
            'last_name' => 'User',
            'employment_status' => 'active',
        ]);

        $job = new DailyAttendanceFinalizerJob('2026-10-15');
        $job->handle(app(AttendanceProcessingService::class));

        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $emp->id,
            'date' => '2026-10-15',
            'status' => 'absent',
        ]);

        $notification = DB::table('notifications')
            ->where('notifiable_id', $admin->id)
            ->first();

        $this->assertNotNull($notification, 'Batch finally() callback should send a summary notification to admins');
        $payload = json_decode($notification->data, true);
        $this->assertSame('attendance', $payload['category'] ?? null);
        $this->assertStringContainsString('2026-10-15', $payload['message'] ?? '');
    }
}
