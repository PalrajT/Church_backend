<?php

namespace App\Http\Controllers\Admin\Child;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildController extends Controller
{
    public function __construct(protected $service = null) {}

    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
                'uuid' => ['string', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Child::formData($request);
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

            $response = Child::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Children retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve children.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function show(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required_without:uuid', 'nullable', 'integer'],
                'uuid' => ['required_without:id', 'nullable', 'string', 'uuid'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if (! $request->id && $request->uuid) {
                $childByUuid = Child::where('uuid', $request->uuid)->first();
                if (! $childByUuid) {
                    return ApiResponse::send(203, null, 'Child not found.');
                }
                $request->merge(['id' => $childByUuid->id]);
            }

            $response = Child::first($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Child retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Child not found.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function checkDuplicate(Request $request)
    {
        try {
            $response = Child::checkDuplicate($request);

            return ApiResponse::send(200, $response, 'Duplicate check completed.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $childData = $request->child_data ?? $request->data;
            if (!$childData || !is_array($childData)) {
                return ApiResponse::send(203, null, 'Child data is required.', true);
            }
            if (!$request->has('child_data')) {
                $request->merge(['child_data' => $childData]);
            }

            $response = $this->service ? $this->service->store($request) : Child::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Child saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save child.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function update(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required_without:uuid', 'nullable', 'integer'],
                'uuid' => ['required_without:id', 'nullable', 'string', 'uuid'],
                'child_data' => ['nullable', 'array'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if (! $request->id && $request->uuid) {
                $childByUuid = Child::where('uuid', $request->uuid)->first();
                if (! $childByUuid) {
                    return ApiResponse::send(203, null, 'Child not found.');
                }
                $request->merge(['id' => $childByUuid->id]);
            }

            $response = Child::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Child updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update child.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required_without:uuid', 'nullable', 'integer'],
                'uuid' => ['required_without:id', 'nullable', 'string', 'uuid'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if (! $request->id && $request->uuid) {
                $childByUuid = Child::where('uuid', $request->uuid)->first();
                if (! $childByUuid) {
                    return ApiResponse::send(203, null, 'Child not found.');
                }
                $request->merge(['id' => $childByUuid->id]);
            }

            $response = Child::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Child deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete child.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function snapshot(Request $request)
    {
        try {
            $response = Child::snapshot($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Snapshot retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Snapshot not found.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function retrySync(Request $request)
    {
        try {
            $response = Child::retrySync($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Registration synced successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to sync registration.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['nullable', 'integer', 'required_without_all:child_id,uuid'],
                'child_id' => ['nullable', 'integer', 'required_without_all:id,uuid'],
                'uuid' => ['nullable', 'string', 'required_without_all:id,child_id'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Child::auditIndex($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Audit logs retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve audit logs.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function duplicateEntries(Request $request)
    {
        try {
            $response = Child::findDuplicateEntries($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Duplicate entries retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve duplicate entries.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function mergeDuplicates(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'target_child_id' => ['required', 'integer'],
                'duplicate_child_id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = Child::mergeDuplicates($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Duplicates merged successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to merge duplicates.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function archived(Request $request)
    {
        try {
            $response = Child::archivedChildren($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Archived children retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve archived children.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function restore(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['required_without:uuid', 'nullable', 'integer'],
                'uuid' => ['required_without:id', 'nullable', 'string', 'uuid'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if (! $request->id && $request->uuid) {
                $childByUuid = Child::where('uuid', $request->uuid)->first();
                if (! $childByUuid) {
                    return ApiResponse::send(203, null, 'Child not found.');
                }
                $request->merge(['id' => $childByUuid->id]);
            }

            $response = Child::restoreChild($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Child restored successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to restore child.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
