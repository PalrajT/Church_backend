<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicRegistrationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'child_data' => 'required|array',
            'child_data.candidate_first_name' => 'nullable|string|max:255',
            'child_data.child_firstname' => 'nullable|string|max:255',
            'child_data.candidate_last_name' => 'nullable|string|max:255',
            'child_data.child_surname' => 'nullable|string|max:255',
            'child_data.parent_first_name' => 'nullable|string|max:255',
            'child_data.parent_last_name' => 'nullable|string|max:255',
            'child_data.father_firstname' => 'nullable|string|max:255',
            'child_data.father_surname' => 'nullable|string|max:255',
            'child_data.mother_firstname' => 'nullable|string|max:255',
            'child_data.mother_surname' => 'nullable|string|max:255',
            'child_data.email_id' => 'nullable|string|max:255',
            'child_data.parent_email' => 'nullable|string|max:255',
            'child_data.moile_no' => 'nullable|string|max:20',
            'child_data.mobile_number' => 'nullable|string|max:20',
            'child_data.parent_mobile' => 'nullable|string|max:20',
            'child_data.sacrament_type' => 'nullable|string|max:100',
            'child_data.parish' => 'nullable|string|max:255',
            'child_data.church' => 'nullable|string|max:255',
            'uuid' => 'nullable|string|uuid',
            'continuation_token' => 'nullable|string|max:512',
            'sacrament_type' => 'nullable|string|max:100',
            'registration_type' => 'nullable|string|max:255',
            'registration_form_id' => 'nullable|string|max:50',
            'course_id' => 'nullable|string|max:100',
            'parish' => 'nullable|string|max:255',
            'church' => 'nullable|string|max:255',
            'churches_id' => 'prohibited',  // F-003: church resolved server-side from link token or parish name only
            'status' => 'nullable|string|max:50',
        ];
    }

    public function messages(): array
    {
        return [
            'child_data.required' => 'Child data is required.',
            'child_data.array' => 'Child data must be an array.',
        ];
    }
}
