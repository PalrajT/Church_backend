<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Settings\BaptismChurchList;
use App\Models\System\Church;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BaptismChurchListController extends Controller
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

            $response = BaptismChurchList::formData($request);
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

            $response = BaptismChurchList::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Baptism church list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve baptism church list.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'church_name' => ['required_without:name', 'string'],
                'name' => ['required_without:church_name', 'string'],
                'churches_id' => ['nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if ($request->has('churches_id')) {
                $ids = BaptismChurchList::parseChurchesIds($request->input('churches_id'));
                $validIds = Church::allFromConfig()->pluck('id')->map(fn ($id) => (int) $id)->all();
                if (! empty($ids) && count(array_diff($ids, $validIds)) > 0) {
                    return ApiResponse::send(203, null, 'One or more selected churches do not exist.', true);
                }
            }

            $response = BaptismChurchList::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Baptism church saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save baptism church.');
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

            $response = BaptismChurchList::archive($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Baptism church status updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update baptism church status.');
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

            $response = BaptismChurchList::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Baptism church deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete baptism church.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
