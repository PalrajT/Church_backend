<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildEmailLogController extends Controller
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

            $response = EmailLog::formData($request);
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

            $response = EmailLog::childIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email logs retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve email logs.');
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
                'to_email' => ['required', 'email'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = EmailLog::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email log created successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to create email log.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function action(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = EmailLog::action($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Action executed successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to execute action.');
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

            $response = EmailLog::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email log deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete email log.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $response = EmailLog::auditIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Audit logs retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve audit logs.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function downloadAttachment(Request $request)
    {
        try {
            return EmailLog::downloadAttachment($request);
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
