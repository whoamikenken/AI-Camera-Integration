<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    use Auditable, HasFactory;

    protected $fillable = [
        'employee_id',
        'date',
        'shift_id',
        'first_clock_in',
        'last_clock_out',
        'total_work_hours',
        'overtime_hours',
        'status',
        'is_late',
        'late_minutes',
        'is_early_out',
        'early_out_minutes',
        'source',
        'remarks',
        'work_day_type',
        'worked_minutes',
        'undertime_minutes',
        'overtime_minutes',
        'approved_overtime_minutes',
        'night_diff_minutes',
        'is_anomaly',
        'anomaly_type',
        'locked_by_payroll_run_id',
    ];

    protected $casts = [
        'date' => 'date',
        'first_clock_in' => 'datetime',
        'last_clock_out' => 'datetime',
        'total_work_hours' => 'float',
        'overtime_hours' => 'float',
        'is_late' => 'boolean',
        'late_minutes' => 'integer',
        'is_early_out' => 'boolean',
        'early_out_minutes' => 'integer',
        'worked_minutes' => 'integer',
        'undertime_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'approved_overtime_minutes' => 'integer',
        'night_diff_minutes' => 'integer',
        'is_anomaly' => 'boolean',
        'locked_by_payroll_run_id' => 'integer',
    ];

    public function setDateAttribute($value): void
    {
        if ($value instanceof \DateTimeInterface) {
            $this->attributes['date'] = $value->format('Y-m-d');
        } elseif (is_string($value) && strlen($value) >= 10) {
            $this->attributes['date'] = substr($value, 0, 10);
        } else {
            $this->attributes['date'] = $value;
        }
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'locked_by_payroll_run_id');
    }

    public function lockedByPayrollRun(): BelongsTo
    {
        return $this->payrollRun();
    }
}
