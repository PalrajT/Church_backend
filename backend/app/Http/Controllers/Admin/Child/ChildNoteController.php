<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Note;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildNoteController extends Controller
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

            $response = Note::formData($request);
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

            $response = Note::childIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Notes retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve notes.');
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
                'content' => ['required', 'string'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Note::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Note created successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to create note.');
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

            $response = Note::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Note deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete note.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $response = Note::auditIndex($request);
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
