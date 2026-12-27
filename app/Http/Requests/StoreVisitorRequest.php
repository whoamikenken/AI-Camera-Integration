<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVisitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_id' => 'nullable|exists:organizations,id',
            'full_name' => 'nullable|string|max:128',
            'first_name' => 'required_without:full_name|string|max:64',
            'last_name' => 'nullable|string|max:64',
            'email' => 'nullable|email|max:128',
            'phone' => 'nullable|string|max:32',
            'company' => 'nullable|string|max:128',
            'id_type' => 'nullable|string|max:32',
            'id_number' => 'nullable|string|max:64',
            'photo' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:5120',
            'photo_path' => 'nullable|string|max:255',
            'photo_base64' => 'nullable|string',
            'photo_url' => 'nullable|string|max:1024',
            'source_stranger_snap_id' => 'nullable|integer|exists:stranger_snaps,id',
            'is_blocked' => 'nullable|boolean',
            'block_reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'biometric_consent_at' => 'nullable|date',
            'biometric_consent_version' => 'nullable|string|max:64',
        ];
    }
}
