<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\WebRegList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebRegListController extends Controller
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

            $response = WebRegList::formData($request);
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
            $validator = Common::validator($request, [
                'page' => ['integer', 'nullable'],
                'limit' => ['integer', 'nullable'],
                'sort' => ['array', 'nullable'],
                'search' => ['array', 'nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = WebRegList::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Web reg list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve web reg list.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'church_name' => ['required', 'string'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = WebRegList::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Web reg list saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save web reg list.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = WebRegList::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Web reg list deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete web reg list.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
