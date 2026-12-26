<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubmitRegularizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if (! $user) {
            return;
        }

        $canManageAttendance = $user->hasRole(['super-admin', 'admin', 'hr-manager'])
            || $user->hasPermission('attendance.manage');

        if (! $canManageAttendance && ! $user->employee) {
            throw new HttpResponseException(response()->json([
                'message' => 'User is not associated with an active employee record.',
            ], 403));
        }
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required',
            'date' => 'required|date',
            'requested_in' => 'nullable|required_without:requested_out|date',
            'requested_out' => 'nullable|required_without:requested_in|date',
            'reason' => 'required|string|max:500',
        ];
    }
}
