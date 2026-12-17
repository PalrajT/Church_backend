<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\ExternalForm\EnrolmentForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EnrolmentFormController extends Controller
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

            $data = EnrolmentForm::formData($request);
            if ($data !== null) {
                return ApiResponse::send(200, $data, 'Enrolment form data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve enrolment form data.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function index(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $data = EnrolmentForm::index($request);
            if ($data !== null) {
                return ApiResponse::send(200, $data, 'Enrolment forms retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve enrolment forms.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving enrolment forms.');
        }
    }

    public function send(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_ids' => 'required|array',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $data = EnrolmentForm::send($request);
            if ($data !== null) {
                return ApiResponse::send(200, $data, 'Enrolment forms sent.');
            }

            return ApiResponse::send(203, null, 'Failed to send enrolment forms.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while sending enrolment forms.');
        }
    }

    public function childForms(Request $request)
    {
        try {
            $data = EnrolmentForm::childForms($request);
            if ($data !== null) {
                return ApiResponse::send(200, $data, 'Child forms retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve child forms.');
        } catch (ValidationException $e) {
            return ApiResponse::send(203, null, collect($e->errors())->flatten()->first() ?? 'Validation failed.', true);
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving child forms.');
        }
    }

    public function formOptions()
    {
        try {
            $options = EnrolmentForm::formOptions();

            return ApiResponse::send(200, $options, 'Enrolment form options retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving enrolment form options.');
        }
    }
}
