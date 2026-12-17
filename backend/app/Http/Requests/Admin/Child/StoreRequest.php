<?php

namespace App\Http\Requests\Admin\Child;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => 'nullable|integer|exists:children,id',
            'child_data' => 'required|array',
            'status' => 'nullable|string|max:255',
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
