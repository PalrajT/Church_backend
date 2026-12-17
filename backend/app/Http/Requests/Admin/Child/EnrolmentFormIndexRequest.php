<?php

namespace App\Http\Requests\Admin\Child;

use Illuminate\Foundation\Http\FormRequest;

class EnrolmentFormIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:100',
            // The tray sends a plain string, other callers send {field, text}.
            'search' => [
                'nullable',
                'max:255',
                function ($attribute, $value, $fail) {
                    if (! is_string($value) && ! (is_array($value) && isset($value['text']))) {
                        $fail('Invalid search input.');
                    }
                },
            ],
            'tab' => 'nullable|string|in:not_sent,sent,completed',
            'sacrament_type' => 'nullable|string|max:255',
            'school' => 'nullable|string|max:255',
            'teacher' => 'nullable|string|max:255',
            'parents_group' => 'nullable|string|max:255',
            'form_type' => 'nullable|string|in:forms,dynamic_forms',
            'form_name' => 'nullable|string|max:255',
            'volunter_contribute' => 'nullable|string|in:yes,no',
        ];
    }

    public function messages(): array
    {
        return [
            'tab.in' => 'Invalid tab selected.',
            'volunter_contribute.in' => 'Invalid voluntary contribution filter.',
        ];
    }
}
