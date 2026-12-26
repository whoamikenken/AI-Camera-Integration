<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckInVisitRequest extends FormRequest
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
