<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\EmailTemplate;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EmailTemplateController extends Controller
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

            $response = EmailTemplate::formData($request);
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

            $response = EmailTemplate::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email templates retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve email templates.');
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
                'name' => ['required_without:id', 'nullable', 'string'],
                'template_content' => ['required', 'string'],
                'apply_module' => ['nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = EmailTemplate::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email template saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save email template.');
        } catch (DomainException $e) {
            return ApiResponse::send(203, null, $e->getMessage());
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function archive(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['nullable', 'integer'],
                'ref_no' => ['nullable', 'string'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = EmailTemplate::archive($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email template status updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update email template status.');
        } catch (DomainException $e) {
            return ApiResponse::send(203, null, $e->getMessage());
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

            $response = EmailTemplate::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Email template deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete email template.');
        } catch (DomainException $e) {
            return ApiResponse::send(203, null, $e->getMessage());
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function preview(Request $request)
    {
        try {
            $response = EmailTemplate::preview($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Preview retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve preview.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
