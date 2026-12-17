<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Tray\TeacherTray;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TeacherTrayController extends Controller
{
    public function formData(Request $request)
    {
        try {
            $data = TeacherTray::formData($request);

            return ApiResponse::send(200, $data, 'Teacher tray form data retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error('TeacherTrayController::formData error', ['error' => $e->getMessage()]);

            return ApiResponse::send(203, null, 'Failed to retrieve teacher tray form data.');
        }
    }

    public function index(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $data = TeacherTray::index($request);
            if ($data !== null) {
                return ApiResponse::send(200, $data, 'Teacher tray list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve teacher tray list.');
        } catch (\Throwable $e) {
            Log::error('TeacherTrayController::index error', ['error' => $e->getMessage()]);

            return ApiResponse::send(203, null, 'Error loading teacher tray list.');
        }
    }

    public function sendBulkEmail(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'recipient_type' => 'required',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $result = TeacherTray::bulkEmail($request);

            return ApiResponse::send(200, $result, "Bulk email sent to {$result['sent_count']} teacher(s).");
        } catch (\Throwable $e) {
            Log::error('TeacherTrayController::sendBulkEmail error', ['error' => $e->getMessage()]);

            return ApiResponse::send(203, null, 'Failed to send bulk email.');
        }
    }

    public function emailLogs(Request $request)
    {
        try {
            $logs = TeacherTray::emailLogs($request);

            return ApiResponse::send(200, $logs, 'Teacher email logs retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error('TeacherTrayController::emailLogs error', ['error' => $e->getMessage()]);

            return ApiResponse::send(203, null, 'Failed to retrieve teacher email logs.');
        }
    }
}
