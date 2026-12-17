<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BaptismRegistrationController extends Controller
{
    /**
     * POST /api/v1/public/baptism/store
     *
     * Create a new baptism registration from public form.
     * No authentication required.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'child_data' => 'required|array',
            'child_data.candidate_first_name' => 'required|string|max:200',
            'child_data.candidate_last_name' => 'required|string|max:100',
            'child_data.date_of_birth' => 'required|string',
            'child_data.father_first_name' => 'required|string|max:100',
            'child_data.father_surname' => 'required|string|max:100',
            'child_data.mother_firstname' => 'required|string|max:100',
            'child_data.mother_surname' => 'required|string|max:100',
            'child_data.mother_maiden_name' => 'required|string|max:100',
            'child_data.street_address' => 'required|string|max:100',
            'child_data.eircode' => 'required|string|max:100',
            'child_data.country' => 'required|string|max:100',
            'child_data.mobile_number' => 'required|string|max:12',
            'child_data.email_address' => 'required|email|max:100',
            'child_data.baptised_parish' => 'required|string',
            'child_data.godfather_fullname' => 'required|string|max:200',
            'child_data.godfather_dob' => 'required|string',
            'child_data.godmother_fullname' => 'required|string|max:200',
            'child_data.godmother_dob' => 'required|string',
            'uuid' => 'nullable|string|uuid',
            'continuation_token' => 'nullable|string',
        ], [
            'child_data.candidate_first_name.required' => 'Child first name is required.',
            'child_data.candidate_last_name.required' => 'Child surname is required.',
            'child_data.date_of_birth.required' => 'Date of birth is required.',
            'child_data.father_first_name.required' => "Father's first name is required.",
            'child_data.father_surname.required' => "Father's surname is required.",
            'child_data.mother_firstname.required' => "Mother's first name is required.",
            'child_data.mother_surname.required' => "Mother's surname is required.",
            'child_data.mother_maiden_name.required' => "Mother's maiden name is required.",
            'child_data.street_address.required' => 'Street address is required.',
            'child_data.eircode.required' => 'Eircode is required.',
            'child_data.country.required' => 'Country is required.',
            'child_data.mobile_number.required' => 'Mobile number is required.',
            'child_data.email_address.required' => 'Email address is required.',
            'child_data.email_address.email' => 'Please enter a valid email address.',
            'child_data.baptised_parish.required' => 'Please select where the child was baptised.',
            'child_data.godfather_fullname.required' => "Godfather's full name is required.",
            'child_data.godfather_dob.required' => "Godfather's date of birth is required.",
            'child_data.godmother_fullname.required' => "Godmother's full name is required.",
            'child_data.godmother_dob.required' => "Godmother's date of birth is required.",
        ]);

        $childData = $request->input('child_data', []);
        $uuid = $request->input('uuid');
        $continuationToken = $request->input('continuation_token') ?? $request->bearerToken();

        $result = Child::storeBaptismRegistration($childData, $uuid, $continuationToken);
        $statusCode = (int) ($result['status_code'] ?? ($result['success'] ? 201 : 400));
        unset($result['status_code']);

        return response()->json($result, $statusCode);
    }
}