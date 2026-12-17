<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\ChildPaymentList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildPaymentListController extends Controller
{
    public function index(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $response = ChildPaymentList::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Payment list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve payment list.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving payment list.');
        }
    }

    public function export(Request $request)
    {
        try {
            $response = ChildPaymentList::export($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Payment list export retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve payment list export.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while exporting payment list.');
        }
    }

    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = ChildPaymentList::formData($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving form data.');
        }
    }
}
