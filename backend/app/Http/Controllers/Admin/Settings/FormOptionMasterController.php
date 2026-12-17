<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\FormOptionMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FormOptionMasterController extends Controller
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

            $response = FormOptionMaster::formData($request);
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

            $response = FormOptionMaster::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form option masters retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve form option masters.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function show(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = FormOptionMaster::first($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form option master retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Form option master not found.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            // Auto-resolve sacrament: like legacy church_michael, accepts integer (1, 2, 3),
            // numeric string ('1', '2'), or name ('First Holy Communion', 'Confirmation', 'fhc', etc.)
            if ($request->has('sacrament') || $request->has('sacrament_type')) {
                $rawSacrament = $request->sacrament ?? $request->sacrament_type;
                $resolvedId = \App\Enums\SacramentType::resolveId($rawSacrament)
                    ?? (is_numeric($rawSacrament) ? (int) $rawSacrament : null);
                if ($resolvedId !== null) {
                    $request->merge(['sacrament' => $resolvedId]);
                }
            }

            $validator = Common::validator($request, [
                'id' => ['nullable', 'integer'],
                'churches_id' => ['nullable', 'integer', function($attr,$value,$fail) {
                    if($value !== null && ! \App\Models\System\Church::findConfig($value)) {
                        $fail('The Selected church is invalid.');
                    }
                }],
                'school_list_id' => ['nullable', 'integer'],
                'sacrament' => ['required'],
                'teacher_list_id' => ['nullable', 'array'],
                'teacher_list_id.*' => ['nullable', 'integer'],
                'status' => ['nullable', 'string', 'in:active,inactive,archived'],
                'sort_order' => ['nullable', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = FormOptionMaster::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form option master saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save form option master.');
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
                'status' => ['nullable', 'string', 'in:active,inactive,archived'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = FormOptionMaster::archive($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form option master status updated.');
            }

            return ApiResponse::send(203, null, 'Failed to update form option master status.');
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

            $response = FormOptionMaster::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form option master deleted.');
            }

            return ApiResponse::send(203, null, 'Failed to delete form option master.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
