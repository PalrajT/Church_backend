<?php

namespace App\Http\Controllers\Public;

use App\Enums\ChildStatus;
use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalForm;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    /**
     * POST /api/v1/external/token
     *
     * Exchange an encrypted external_key for a short-lived JWT.
     * Called by the church-external frontend when it loads with the link.
     * Includes email_verified claim if email has been verified.
     *
     * @param  Request  $request  { external_key: string }
     */
    public function getExternalToken(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'external_key' => 'required|string',
            ]);

            // Decrypt the external_key to verify it's valid and not expired
            $externalKey = Common::decrypt($request->external_key);
            if (! $externalKey) {
                return ApiResponse::send(400, null, 'Invalid link.');
            }

            $externalDetails = json_decode($externalKey, true);
            if (! $externalDetails || ! isset($externalDetails['expires_at'])) {
                return ApiResponse::send(400, null, 'Invalid link data.');
            }

            // Check if the link itself has expired
            if ($externalDetails['expires_at'] < time()) {
                return ApiResponse::send(401, null, 'Link expired. Please request a new one.');
            }

            // Check if email has been verified for this external form
            $emailVerified = false;
            $externalFormId = $externalDetails['external_form_id'] ?? null;
            if ($externalFormId) {
                $externalForm = ExternalForm::find($externalFormId);
                if ($externalForm) {
                    $emailVerified = $externalForm->isEmailVerified();
                }
            }

            // Generate short-lived JWT (90 minutes) containing the external_key
            $tokenData = [
                'external_key' => $request->external_key,
                'expires_at' => now()->addMinutes(90)->timestamp,
                'email_verified' => $emailVerified,
            ];

            $token = Token::encode($tokenData);

            if (! $token) {
                return ApiResponse::send(500, null, 'Failed to generate token.');
            }

            return response()->json([
                'success' => true,
                'token' => $token,
                'email_verified' => $emailVerified,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (Exception $e) {
            Log::error('getExternalToken failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/external/child-info
     *
     * Get basic child and form info for the email verification page.
     * Decrypts the external key to identify the child and form.
     *
     * @param  Request  $request  { external_key: string }
     */
    public function childInfo(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'external_key' => 'required|string',
            ]);

            $externalKey = Common::decrypt($request->external_key);
            if (! $externalKey) {
                return ApiResponse::send(400, null, 'Invalid link.');
            }

            $externalDetails = json_decode($externalKey, true);
            if (! $externalDetails || ! isset($externalDetails['expires_at'])) {
                return ApiResponse::send(400, null, 'Invalid link data.');
            }

            if ($externalDetails['expires_at'] < time()) {
                return ApiResponse::send(401, null, 'Link expired. Please request a new one.');
            }

            $childId = $externalDetails['child_id'] ?? null;
            $externalFormId = $externalDetails['external_form_id'] ?? null;

            if (! $childId || ! $externalFormId) {
                return ApiResponse::send(400, null, 'Invalid link data.');
            }

            $child = Child::find($childId);
            if (! $child) {
                return ApiResponse::send(404, null, 'Child record not found.');
            }

            $assignedForm = $externalFormId ? AssignedForm::findByExternalFormId($externalFormId, $childId) : null;
            $childData = is_array($child->child_data) ? $child->child_data : [];
            $churchName = $assignedForm?->church_name ?: ($childData['church'] ?? $childData['parish'] ?? $child->church_name ?? '');
            $sacramentType = $assignedForm?->sacrament_type ?: ($childData['sacrament_type'] ?? $childData['registration_type'] ?? $child->sacrament_type ?? 'Sacramental Registration');

            $parentName = trim(($childData['father_first_name'] ?? '').' '.($childData['father_last_name'] ?? ''))
                ?: trim(($childData['mother_first_name'] ?? '').' '.($childData['mother_last_name'] ?? ''))
                ?: ($childData['parent_name'] ?? 'Parent');
            $parentFirstName = $childData['father_first_name'] ?? $childData['mother_first_name'] ?? $childData['parent_first_name'] ?? $parentName;

            return response()->json([
                'success' => true,
                'data' => [
                    'child_name' => $child->child_name ?? '',
                    'church_name' => $churchName,
                    'sacrament_type' => $sacramentType,
                    'parent_name' => $parentName,
                    'parent_first_name' => $parentFirstName,
                ],
                'child_name' => $child->child_name ?? '',
                'church_name' => $churchName,
                'sacrament_type' => $sacramentType,
                'parent_name' => $parentName,
                'parent_first_name' => $parentFirstName,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (Exception $e) {
            Log::error('childInfo failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/external/verify-email
     *
     * Verify that the provided email matches the child's registered email.
     * Used as a gate before allowing access to the external form.
     * Persists verification state in external_forms table.
     *
     * @param  Request  $request  { external_key: string, email: string }
     */
    public function verifyExternalEmail(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'external_key' => 'required|string',
                'email' => 'required|email',
            ]);

            $externalKey = Common::decrypt($request->external_key);
            if (! $externalKey) {
                return ApiResponse::send(400, null, 'Invalid link.');
            }

            $externalDetails = json_decode($externalKey, true);
            if (! $externalDetails || ! isset($externalDetails['expires_at'])) {
                return ApiResponse::send(400, null, 'Invalid link data.');
            }

            if ($externalDetails['expires_at'] < time()) {
                return ApiResponse::send(401, null, 'Link expired. Please request a new one.');
            }

            $childId = $externalDetails['child_id'] ?? null;
            $externalFormId = $externalDetails['external_form_id'] ?? null;

            if (! $childId) {
                return ApiResponse::send(400, null, 'Invalid link data.');
            }

            $child = Child::find($childId);
            if (! $child) {
                return ApiResponse::send(404, null, 'Child record not found.');
            }

            // Once approved, the external re-entry link is dead.
            if ($child->status === ChildStatus::Approved->value) {
                return ApiResponse::send(422, null, 'Link Expired!');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $candidates = array_filter([
                $childData['email_address'] ?? null,
                $childData['email'] ?? null,
                $childData['parent_email'] ?? null,
                $childData['email_id'] ?? null,
            ]);

            if (empty($candidates)) {
                return ApiResponse::send(422, null, 'No registered email found for this child. Please contact the parish office.');
            }

            $inputEmail = strtolower(trim((string) $request->email));
            $matched = false;
            foreach ($candidates as $candidate) {
                if (strtolower(trim((string) $candidate)) === $inputEmail) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return ApiResponse::send(422, null, 'Email does not match the registered email for this child.');
            }

            // Persist email verification state in external_forms table
            $externalForm = null;
            if ($externalFormId) {
                $externalForm = ExternalForm::find($externalFormId);
            }
            if (! $externalForm && $childId) {
                $externalForm = ExternalForm::where('child_id', $childId)->orderByDesc('id')->first();
            }
            if ($externalForm) {
                $externalForm->markEmailVerified();
            }

            return response()->json([
                'success' => true,
                'message' => 'Email verified successfully.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (Exception $e) {
            Log::error('verifyExternalEmail failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/public/track-application
     *
     * Public application status lookup gated by both child UUID and registered email.
     */
    public function trackApplication(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'uuid' => 'required|uuid',
                'email' => 'required|email',
            ]);

            $child = Child::with(['applicationStatus', 'receipts'])
                ->where('uuid', $request->input('uuid'))
                ->first();

            if (! $child) {
                return ApiResponse::send(404, null, 'Application not found.');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $candidates = array_filter([
                $child->email_address,
                $childData['email_address'] ?? null,
                $childData['email'] ?? null,
                $childData['father_email'] ?? null,
                $childData['mother_email'] ?? null,
            ]);

            $inputEmail = strtolower(trim((string) $request->input('email')));
            $matched = false;
            foreach ($candidates as $candidate) {
                if (strtolower(trim((string) $candidate)) === $inputEmail) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return ApiResponse::send(404, null, 'Application not found.');
            }

            $certificateStatus = $childData['certificate_status']
                ?? $childData['baptism_certificate_status']
                ?? null;

            return ApiResponse::send(200, [
                'uuid' => $child->uuid,
                'candidate_name' => trim(($child->candidate_first_name ?? '').' '.($child->candidate_last_name ?? '')),
                'sacrament_type' => $child->sacrament_type,
                'parish' => $child->parish ?? $child->church_name,
                'status' => $child->status,
                'application_status' => $child->applicationStatus ? [
                    'id' => $child->applicationStatus->id,
                    'name' => $child->applicationStatus->name ?? $child->applicationStatus->status_name ?? null,
                ] : null,
                'baptism_certificate' => [
                    'uploaded' => ! empty($child->baptism_certificate_file) || ! empty($childData['baptism_certificate_file']),
                    'status' => $certificateStatus,
                ],
                'payment' => $child->paymentSummary(),
                'submitted_at' => $child->created_at?->toIso8601String(),
            ], 'Application status retrieved successfully.');
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (Exception $e) {
            Log::error('trackApplication failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }
}
