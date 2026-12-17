<?php

namespace App\Http\Controllers\Admin\Tray;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Tray\SubmittedList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SubmittedListController extends Controller
{
    public function __construct(protected $submittedListService = null) {}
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

            $response = SubmittedList::formData($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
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

            $response = SubmittedList::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Submitted list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve submitted list.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving submitted list.');
        }
    }

    public function waitingList(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $response = SubmittedList::waitingList($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Waiting list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve waiting list.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving waiting list.');
        }
    }

    public function unpaidList(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $response = SubmittedList::unpaidList($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Unpaid list retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve unpaid list.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving unpaid list.');
        }
    }

    public function export(Request $request)
    {
        try {
            $response = SubmittedList::export($request);
            if ($response !== null) {
                return ApiResponse::send(200, $response, 'Submitted list export retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve submitted list export.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while exporting submitted list.');
        }
    }

    public function show(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::show($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Submitted list item retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Submitted list item not found.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving submitted list item.');
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
                'child_data' => 'required|array',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Submitted list item saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save submitted list item.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while saving submitted list item.');
        }
    }

    public function bulkArchive(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'ids' => 'required|array|min:1',
                'ids.*' => 'required',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::bulkArchive($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Items archived successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to archive items.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while archiving items.');
        }
    }

    public function delete(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Item deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete item.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while deleting item.');
        }
    }

    public function certificateReview(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::certificateReview($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Certificate review data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve certificate review data.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving certificate review data.');
        }
    }

    public function updateCertificate(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::updateCertificate($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Certificate updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update certificate.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while updating certificate.');
        }
    }

    public function downloadCertificate(Request $request)
    {
        try {
            $download = SubmittedList::downloadCertificate($request);
            if ($download) {
                return $download;
            }

            return ApiResponse::send(404, null, 'Certificate not found.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while downloading certificate.');
        }
    }

    public function auditLog(Request $request)
    {
        try {
            $response = SubmittedList::auditLog($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Audit logs retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve audit logs.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving audit logs.');
        }
    }

    public function updateSacrament(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => 'required_without:uuid',
                'uuid' => 'required_without:id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = SubmittedList::updateSacrament($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Sacrament updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update sacrament.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while updating sacrament.');
        }
    }

    /**
     * Consolidated action handler for submitted list items.
     * Supported actions: approve, reject, complete, archive, send-email, update-status
     */
    public function action(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'uuid' => 'required|string',
                'action' => 'required|string',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = $this->submittedListService
                ? $this->submittedListService->performAction($request)
                : SubmittedList::action($request);

            if ($response) {
                return ApiResponse::send(200, $response, 'Action completed successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to perform action.');
        } catch (\DomainException|\InvalidArgumentException $e) {
            return ApiResponse::send(422, null, $e->getMessage());
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500, null, 'Internal server error.');
        }
    }
}
