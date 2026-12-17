<?php

namespace App\Http\Requests\Admin\Child;

use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:100',
            'search' => 'nullable',
            'status' => 'nullable|string',
            'sacrament_type' => 'nullable|string|max:255',
            'school' => 'nullable|string|max:255',
            'teacher' => 'nullable|string|max:255',
            'parents_group' => 'nullable|string|max:255',
        ];
    }
}
