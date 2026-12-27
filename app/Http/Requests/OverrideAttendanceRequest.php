<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OverrideAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => 'sometimes|required|string|in:present,absent,late,early_out,late_and_early_out,half_day,on_leave,holiday,weekend,rest_day,incomplete',
            'total_work_hours' => 'nullable|numeric|min:0',
            'overtime_hours' => 'nullable|numeric|min:0',
            'is_late' => 'nullable|boolean',
            'late_minutes' => 'nullable|integer|min:0',
            'is_early_out' => 'nullable|boolean',
            'early_out_minutes' => 'nullable|integer|min:0',
            'remarks' => 'required|string|max:500',
        ];
    }
}
