<?php

namespace App\Http\Controllers\Public;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Jobs\Pdf\GeneratePdfJob;
use App\Models\Child\Receipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReceiptPdfController extends Controller
{
    /**
     * GET|POST /admin/receipt/{uuid}/pdf (also /public/receipt/{uuid}/pdf)
     *
     * If PDF exists on disk, serve it directly.
     * Otherwise, dispatch sync generation and serve the resulting file.
     */
    public function generatePdf(Request $request, string $uuid): SymfonyResponse|JsonResponse
    {
        try {
            $receipt = Receipt::where('uuid', $uuid)->first();

            if (! $receipt) {
                return ApiResponse::send(404, null, 'Receipt not found.');
            }

            if ($receipt->payment_type === 'fee_waiver' || strtolower($receipt->payment_method ?? '') === 'fee waiver') {
                return ApiResponse::send(422, null, 'Fee waivers are adjustments and do not have a payment receipt.');
            }

            $childId = $receipt->child_id;
            $filename = 'Receipt_'.$uuid.'_'.($receipt->paid_at?->format('Y-m-d') ?? now()->format('Y-m-d')).'.pdf';
            $path = storage_path("app/receipts/{$childId}/{$filename}");

            // Generate PDF synchronously if not already on disk
            if (! file_exists($path)) {
                GeneratePdfJob::dispatchSync(
                    type: 'receipt',
                    childId: (int) $childId,
                    receiptUuid: $uuid,
                );
            }

            if (file_exists($path)) {
                $download = $request->boolean('download', false) || $request->query('download') === '1';

                // Receipts are sensitive financial documents — never cache.
                $noCache = ['Cache-Control' => 'private, no-store, no-cache, must-revalidate', 'Pragma' => 'no-cache'];

                if ($download) {
                    return response()->download($path, $filename, $noCache);
                }

                return response()->file($path, $noCache + [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$filename.'"',
                ]);
            }

            return ApiResponse::send(500, null, 'Failed to generate receipt PDF.');
        } catch (\Exception $e) {
            Log::error('Failed to dispatch receipt PDF job', [
                'receipt_uuid' => $uuid,
                'error' => $e->getMessage(),
            ]);

            return ApiResponse::send(500, null, 'Failed to generate receipt PDF.');
        }
    }
}
