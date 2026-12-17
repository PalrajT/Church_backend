<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\PolicyTermsTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PolicyTermsTemplateController extends Controller
{
    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = PolicyTermsTemplate::formData($request);

            return ApiResponse::send(200, $response, 'Form data retrieved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function index(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'page' => ['integer', 'nullable'],
                'limit' => ['integer', 'nullable'],
                'sort' => ['array', 'nullable'],
                'search' => ['array', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = PolicyTermsTemplate::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Policy and terms templates retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve policy and terms templates.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['nullable', 'integer'],
                'category' => ['required_without:id', 'nullable', 'in:policy,terms'],
                'template_type' => ['nullable', 'string', 'max:64'],
                'name' => ['required_without:id', 'nullable', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:255'],
                'content' => ['required', 'string'],
                'is_default' => ['nullable', 'boolean'],
                'status' => ['nullable', 'in:active,inactive'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = PolicyTermsTemplate::store($request);

            return ApiResponse::send(200, $response, 'Policy/terms template saved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function archive(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = PolicyTermsTemplate::archive($request);

            return ApiResponse::send(200, $response, 'Policy/terms template status updated successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = PolicyTermsTemplate::deleteRecord($request);

            return ApiResponse::send(200, $response, 'Policy/terms template deleted successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function publicActive(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'category' => ['nullable', 'in:policy,terms'],
                'churches_id' => ['nullable', 'integer'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $templates = PolicyTermsTemplate::publicActive(
                $request->input('category'),
                $request->filled('churches_id') ? (int) $request->input('churches_id') : null
            );

            return ApiResponse::send(200, ['templates' => $templates], 'Active policy/terms templates retrieved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
