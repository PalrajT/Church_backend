<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\QuestionBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class QuestionBuilderController extends Controller
{
    public function __construct(protected $service = null) {}

    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = QuestionBuilder::formData($request);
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

            $response = QuestionBuilder::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Question builder retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve question builder.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'name' => ['required', 'string'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = QuestionBuilder::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Question builder saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save question builder.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function preview(Request $request)
    {
        try {
            $response = QuestionBuilder::preview($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Preview retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve preview.');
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

            $response = QuestionBuilder::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Question builder deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete question builder.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
