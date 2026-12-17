<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\System\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditLogController extends Controller
{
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

            $response = Audit::index($request);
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
