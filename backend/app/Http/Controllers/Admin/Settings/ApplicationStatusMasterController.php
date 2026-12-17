<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\ApplicationStatusMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ApplicationStatusMasterController extends Controller
{
    /**
     * Return active statuses from application_status_master.
     */
    public function index(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'exclude_incomplete' => ['nullable', 'boolean'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = ApplicationStatusMaster::index($request);

            return ApiResponse::send(200, $response, 'Application statuses retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
