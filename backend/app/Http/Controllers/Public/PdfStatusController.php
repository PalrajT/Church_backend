<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PdfStatusController extends Controller
{
    /**
     * POST /admin/pdf/status
     *
     * Check if a generated PDF exists on disk and return its info.
     */
    public function checkStatus(Request $request): JsonResponse
    {
        $request->validate([
            'type' => 'required|in:registration,receipt',
            'child_id' => 'required|integer|exists:children,id',
            'receipt_uuid' => 'nullable|string',
        ]);

        $child = Child::find($request->child_id);
        $childData = is_array($child->child_data) ? $child->child_data : [];

        if ($request->type === 'registration') {
            $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $childData['candidate_first_name'] ?? 'Child');
            $filename = "Registration_Form_{$safeName}.pdf";
            $path = storage_path("app/registrations/{$child->id}/{$filename}");
        } else {
            $receiptUuid = $request->receipt_uuid;
            if (! $receiptUuid) {
                $receipt = Receipt::where('child_id', $child->id)
                    ->where('status', 'completed')
                    ->latest('id')
                    ->first();
                $receiptUuid = $receipt?->uuid;
            }

            if (! $receiptUuid) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'status' => 'not_found',
                    'message' => __('No completed receipt found for this child.'),
                ], 404);
            }

            $receipt = Receipt::where('uuid', $receiptUuid)->first();
            $filename = 'Receipt_'.$receiptUuid.'_'.($receipt->paid_at?->format('Y-m-d') ?? now()->format('Y-m-d')).'.pdf';
            $path = storage_path("app/receipts/{$child->id}/{$filename}");
        }

        $exists = file_exists($path);
        $status = $exists ? 'completed' : 'pending';
        $payload = [
            'status' => $status,
            'exists' => $exists,
            'filename' => $exists ? $filename : null,
        ];

        return response()->json([
            'success' => true,
            'data' => $payload,
            'message' => __($exists ? 'PDF is available.' : 'PDF generation is pending.'),
        ] + $payload);
    }
}
