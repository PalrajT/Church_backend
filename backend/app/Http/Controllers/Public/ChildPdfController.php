<?php

namespace App\Http\Controllers\Public;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Jobs\Pdf\GeneratePdfJob;
use App\Models\Child\Child;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ChildPdfController extends Controller
{
    /**
     * POST /admin/child/{id}/pdf
     *
     * If PDF exists on disk, serve it directly.
     * Otherwise, dispatch async generation and return job info.
     */
    public function generatePdfByUuid(Request $request, string $uuid): SymfonyResponse|JsonResponse
    {
        $child = Child::where('uuid', $uuid)->first();
        if (! $child) {
            return ApiResponse::send(404, null, 'Registration not found.');
        }

        return $this->serveChildPdf($request, $child);
    }

    public function generatePdf(Request $request, $id = null): SymfonyResponse|JsonResponse
    {
        $childId = $id ?? $request->input('child_id');

        if (! $childId) {
            return ApiResponse::send(422, null, 'Child ID is required.');
        }

        $child = Child::find($childId);
        if (! $child) {
            return ApiResponse::send(404, null, 'Child not found.');
        }

        return $this->serveChildPdf($request, $child);
    }

    protected function serveChildPdf(Request $request, Child $child): SymfonyResponse|JsonResponse
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $childData['candidate_first_name'] ?? 'Child');
        $filename = "Registration_Form_{$safeName}.pdf";
        $path = storage_path("app/registrations/{$child->id}/{$filename}");

        // Generate PDF synchronously if not already on disk
        if (! file_exists($path)) {
            GeneratePdfJob::dispatchSync(
                type: 'registration',
                childId: (int) $child->id,
            );
        }

        if (file_exists($path)) {
            $download = $request->boolean('download', false) || $request->query('download') === '1';

            if ($download) {
                return response()->download($path, $filename);
            }

            return response()->file($path, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        return ApiResponse::send(500, null, 'Failed to generate registration PDF.');
    }

    /**
     * POST /admin/child/{id}/pdf/info
     *
     * Get PDF info (filename, exists) without streaming the file.
     */
    public function getPdfInfo($id): JsonResponse
    {
        $child = Child::find($id);
        if (! $child) {
            return ApiResponse::send(404, null, 'Child not found.');
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $childData['candidate_first_name'] ?? 'Child');
        $filename = "Registration_Form_{$safeName}.pdf";
        $path = storage_path("app/registrations/{$child->id}/{$filename}");
        $exists = file_exists($path);

        return response()->json([
            'success' => true,
            'data' => [
                'filename' => $filename,
                'exists' => $exists,
            ],
            'message' => '',
            'filename' => $filename,
            'exists' => $exists,
        ]);
    }
}
