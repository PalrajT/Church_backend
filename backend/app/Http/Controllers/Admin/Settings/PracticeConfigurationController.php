<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\PracticeConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PracticeConfigurationController extends Controller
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

            $response = PracticeConfiguration::formData($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function index(Request $request)
    {
        try {
            $response = PracticeConfiguration::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Practice configuration retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve practice configuration.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            if ($request->hasFile('logo')) {
                $validator = Common::validator($request, [
                    'logo' => ['file', 'mimes:png,jpg,jpeg', 'max:2048'],
                ]);
                if ($validator && $validator->fails()) {
                    return ApiResponse::send(203, null, $validator->errors()->first(), true);
                }
            }

            $response = PracticeConfiguration::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Practice configuration saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save practice configuration.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $response = PracticeConfiguration::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Practice configuration deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete practice configuration.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
