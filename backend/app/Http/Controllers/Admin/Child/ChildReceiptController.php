<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Receipt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildReceiptController extends Controller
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

            $response = Receipt::formData($request);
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
            if ($error = $this->validateIndexRequest($request, ['child_id' => ['required', 'integer']])) {
                return $error;
            }

            $response = Receipt::childIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Receipts retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve receipts.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['required', 'integer'],
                'amount' => ['required', 'numeric'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Receipt::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Receipt saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save receipt.');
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

            $response = Receipt::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Receipt deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete receipt.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $response = Receipt::auditIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Audit logs retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve audit logs.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
