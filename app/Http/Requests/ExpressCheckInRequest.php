<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExpressCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nda_signed')) {
            $raw = $this->input('nda_signed');
            if ($raw !== null && $raw !== '') {
                $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $this->merge(['nda_signed' => $parsed]);
                }
            }
        }
    }

    public function rules(): array
    {
        return [
            'visitor_id' => 'nullable|integer|exists:visitors,id',
            'full_name' => 'nullable|string|max:128',
            'first_name' => 'required_without_all:visitor_id,full_name|nullable|string|max:64',
            'last_name' => 'nullable|string|max:64',
            'company' => 'nullable|string|max:128',
            'phone' => 'nullable|string|max:32',
            'email' => 'nullable|email|max:128',
            'id_type' => 'nullable|string|max:32',
            'id_number' => 'nullable|string|max:64',
            'notes' => 'nullable|string|max:1000',
            'host_employee_id' => 'nullable|integer|exists:employees,id',
            'purpose' => 'nullable|string|max:64',
            'purpose_detail' => 'nullable|string|max:500',
            'badge_number' => 'nullable|string|max:64',
            'nda_signed' => 'nullable|boolean',
            'expires_at' => 'nullable|date',
            'expected_departure' => 'nullable|date',
            'photo' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:5120',
            'photo_base64' => 'nullable|string',
            'photo_url' => 'nullable|string|max:1024',
            'source_stranger_snap_id' => 'nullable|integer|exists:stranger_snaps,id',
        ];
    }
}
