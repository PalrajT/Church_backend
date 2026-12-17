<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildDemographicsController extends Controller
{
    public function show(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Child::childDemographics($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Demographics retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve demographics.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function update(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Child::updateChildDemographics($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Demographics updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update demographics.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $response = Common::paginateWithDefaults(
                $child->audits()->with('user')->orderBy('id', 'desc'),
                $request
            );

            return ApiResponse::send(200, $response, 'Audit logs retrieved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
