<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildAttachmentController extends Controller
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

            $response = Attachment::formData($request);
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

            $response = Attachment::childIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Attachments retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve attachments.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'entity_id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Attachment::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Attachment uploaded successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to upload attachment.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function download(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Attachment::download($request);
            if ($response) {
                return $response;
            }

            return ApiResponse::send(203, null, 'Failed to download attachment.');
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

            $response = Attachment::archive($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Attachment archived successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to archive attachment.');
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

            $response = Attachment::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Attachment deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete attachment.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $response = Attachment::auditIndex($request);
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
