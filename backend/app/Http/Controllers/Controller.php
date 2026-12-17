<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Validate standard paginated index request parameters.
     *
     * Returns a 203 ApiResponse when validation fails, or null when valid.
     */
    protected function validateIndexRequest(Request $request, array $extraRules = []): ?JsonResponse
    {
        $rules = array_merge([
            'page' => ['integer', 'nullable', 'min:1'],
            'limit' => ['integer', 'nullable', 'min:1', 'max:100'],
            'per_page' => ['integer', 'nullable', 'min:1', 'max:100'],
            'sort' => ['array', 'nullable'],
            'search' => ['nullable'],
        ], $extraRules);

        $validator = Common::validator($request, $rules);
        if ($validator && $validator->fails()) {
            return ApiResponse::send(203, null, $validator->errors()->first(), true);
        }

        return null;
    }
}
