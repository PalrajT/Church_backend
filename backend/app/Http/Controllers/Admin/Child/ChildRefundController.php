<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\ChildRefund;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildRefundController extends Controller
{
    public function index(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['nullable', 'integer'],
                'receipt_id' => ['nullable', 'integer'],
                'page' => ['nullable', 'integer'],
                'limit' => ['nullable', 'integer'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = ChildRefund::index($request);

            return ApiResponse::send(200, $response, 'Refund list retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['nullable', 'integer'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = ChildRefund::formData($request);

            return ApiResponse::send(200, $response, 'Refund form data retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['required', 'integer'],
                'receipt_id' => ['nullable', 'integer'],
                'amount' => ['required', 'numeric', 'gt:0'],
                'refund_method' => ['nullable', 'in:manual,stripe,aib,bank_transfer,cash'],
                'gateway_refund_id' => ['nullable', 'string', 'max:255'],
                'reason' => ['nullable', 'string', 'max:1000'],
                'status' => ['nullable', 'in:completed,pending,failed'],
                'mark_child_refunded' => ['nullable', 'boolean'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = ChildRefund::store($request);

            return ApiResponse::send(200, $response, 'Refund recorded successfully.');
        } catch (DomainException $e) {
            return ApiResponse::send(422, null, $e->getMessage());
        } catch (\Throwable $e) {
            Log::error($e);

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

            $response = ChildRefund::deleteRecord($request);

            return ApiResponse::send(200, $response, 'Refund deleted successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
