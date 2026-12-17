<?php

namespace App\Http\Controllers\Public;

use App\Enums\ChildStatus;
use App\Events\Child\ChildStatusChanged;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalForm;
use App\Models\ExternalForm\ExternalFormConfig;
use App\Services\Email\EmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ExternalFormController extends Controller
{
    /**
     * POST /api/v1/external/form/data
     *
     * Get form config + pre-filled data.
     * Requires auth.external middleware.
     *
     * @param  Request  $request  { external_details: { child_id, external_form_id, expires_at } }
     */
    public function formData(Request $request): JsonResponse
    {
        try {
            $externalDetails = $request->external_details;
            $childId = $externalDetails['child_id'] ?? null;
            $externalFormId = $externalDetails['external_form_id'] ?? null;

            if (! $childId || ! $externalFormId) {
                return ApiResponse::send(400, null, 'Invalid token data.');
            }

            $externalForm = ExternalForm::where('id', $externalFormId)
                ->where('child_id', $childId)
                ->first();

            if (! $externalForm) {
                return ApiResponse::send(404, null, 'Form not found.');
            }

            if ($externalForm->status == 3) {
                return ApiResponse::send(400, null, 'Form already submitted.');
            }

            $assignedForm = AssignedForm::findByExternalFormId($externalFormId, $childId);
            $child = Child::find($childId);

            // Certificate re-entry mode: admin rejected the cert — show the 6-field
            // cert form instead of the config-driven full form.
            if ($child && $this->isCertOnlyMode($child)) {
                return response()->json($this->certOnlyFormData($child, $externalForm, $assignedForm));
            }

            // Get form config
            $config = null;
            if ($assignedForm) {
                $config = ExternalFormConfig::find($assignedForm->external_form_config_id);
            }

            // Fallback: get config from church_name/sacrament_type
            if (! $config && $assignedForm) {
                $config = ExternalFormConfig::getConfig(
                    $assignedForm->church_name,
                    $assignedForm->sacrament_type
                );
            }

            if (! $config) {
                return ApiResponse::send(404, null, 'Form configuration not found.');
            }

            // Build form fields with pre-filled values
            $childData = $child ? (is_array($child->child_data) ? $child->child_data : []) : [];
            $existingData = is_array($externalForm->form_data) ? $externalForm->form_data : [];

            $fields = collect($config->fields)->map(function ($field) use ($childData, $existingData) {
                $key = $field['key'];
                $source = $field['source'] ?? 'child_data';

                // Pre-fill: existing form data > child_data > default
                if (isset($existingData[$key]) && $existingData[$key] !== '') {
                    $field['value'] = $existingData[$key];
                } elseif ($source === 'child_data' && isset($childData[$key])) {
                    $field['value'] = $childData[$key];
                } else {
                    $field['value'] = $field['default'] ?? '';
                }

                return $field;
            })->toArray();

            return response()->json([
                'success' => true,
                'data' => [
                    'child_id' => $childId,
                    'child_name' => $child->child_name ?? '',
                    'sacrament_type' => $assignedForm->sacrament_type ?? '',
                    'church_name' => $assignedForm->church_name ?? '',
                    'fields' => $fields,
                    'already_submitted' => $externalForm->status == 3,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('formData failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/external/form/store
     *
     * Save draft or submit form.
     * Requires auth.external middleware.
     *
     * @param  Request  $request  { form_data: array, status: 2|3 }
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'form_data' => 'required|array',
                'status' => 'required|integer|in:2,3', // 2=draft, 3=submitted
                'mode' => 'nullable|string',
            ]);

            $externalDetails = $request->external_details;
            $childId = $externalDetails['child_id'] ?? null;
            $externalFormId = $externalDetails['external_form_id'] ?? null;

            if (! $childId || ! $externalFormId) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Invalid token data.'),
                ], 400);
            }

            $externalForm = ExternalForm::where('id', $externalFormId)
                ->where('child_id', $childId)
                ->first();

            if (! $externalForm) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Form not found.'),
                ], 404);
            }

            if ($externalForm->status == 3) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Form already submitted.'),
                ], 409);
            }

            $child = Child::find($childId);

            // Certificate re-entry mode: dedicated 6-field cert submit path.
            if (($request->mode ?? null) === 'baptism_cert_only' && $child) {
                return $this->storeCertOnly($request, $child, $externalForm, $childId);
            }

            // Save form data with optimistic locking to prevent concurrent edit conflicts
            $lockData = [
                'form_data' => $request->form_data,
                'status' => 2, // Save as draft first
            ];

            $updateSuccess = $externalForm->lockedUpdate($lockData);

            if (! $updateSuccess) {
                // Version mismatch - concurrent edit detected
                Log::warning('Concurrent edit detected for external form', [
                    'external_form_id' => $externalForm->id,
                    'child_id' => $childId,
                ]);

                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Form was modified by another session. Please reload and try again.'),
                    'conflict' => true,
                ], 409);
            }

            // Reload model to get updated version
            $externalForm->refresh();

            // If final submission requested (status=3), attempt sync to main DB
            if ($request->status == 3) {
                $syncSuccess = $this->syncToMainDb($externalForm, $childId, $request->form_data);

                if ($syncSuccess) {
                    // Only mark as submitted AFTER successful sync
                    $externalForm->lockedUpdate(['status' => 3]);
                } else {
                    // Sync failed - keep as draft so user can retry
                    Log::error('Sync failed for external form, keeping as draft', [
                        'external_form_id' => $externalForm->id,
                        'child_id' => $childId,
                    ]);

                    return response()->json([
                        'success' => false,
                        'data' => null,
                        'message' => __('Form saved as draft. Please try submitting again.'),
                        'saved_as_draft' => true,
                    ], 500);
                }
            }

            $message = $request->status == 3
                ? __('Form submitted successfully. Thank you!')
                : __('Draft saved successfully.');

            return response()->json([
                'success' => true,
                'data' => null,
                'message' => $message,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (\Exception $e) {
            Log::error('store failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(500);
        }
    }

    /**
     * Cert re-entry mode is active when the admin rejected the baptismal
     * certificate and the child is still awaiting re-submission (SENT/RESENT).
     */
    private function isCertOnlyMode(Child $child): bool
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        if ($child->baptism_cert_verify_status === 'rejected' || ! empty($childData['baptism_cert_rejected_at'])) {
            return true;
        }

        return in_array($child->status, [ChildStatus::Sent->value, ChildStatus::Resent->value], true);
    }

    /**
     * Build the cert-only form payload (6 fields + metadata).
     * Prefill: main children.child_data wins over external form_data.
     */
    private function certOnlyFormData(Child $child, ExternalForm $externalForm, ?AssignedForm $assignedForm): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];
        $existingData = is_array($externalForm->form_data) ? $externalForm->form_data : [];

        $keys = [
            'child_daptism_place',
            'child_baptised_other',
            'child_state_region',
            'baptism_church_email',
            'child_daptism_date',
            'hid_child_baptism',
        ];

        $valueFor = function (string $key) use ($childData, $existingData) {
            if (! empty($childData[$key]) && $childData[$key] !== '') {
                return (string) $childData[$key];
            }
            if (! empty($existingData[$key]) && $existingData[$key] !== '') {
                return (string) $existingData[$key];
            }

            return '';
        };

        $place = $valueFor('child_daptism_place');
        $other = $valueFor('child_baptised_other');
        $isOther = $this->isOtherBaptismPlace($place, $other);

        $labels = [
            'child_daptism_place' => ['Church of Baptism', 'select'],
            'child_baptised_other' => ['Name of Church', 'text'],
            'child_state_region' => ['State / Region', 'text'],
            'baptism_church_email' => ['Church Email', 'email'],
            'child_daptism_date' => ['Date of Baptism', 'date'],
            'hid_child_baptism' => ["I don't have the baptismal certificate", 'checkbox'],
        ];

        $fields = [];
        foreach ($keys as $key) {
            [$label, $type] = $labels[$key];
            $fields[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'section' => 'Baptism Certificate',
                'page' => 1,
                'required' => $key !== 'hid_child_baptism' && $key !== 'child_baptised_other',
                'source' => 'child_data',
                'value' => $key === 'hid_child_baptism'
                    ? ($valueFor($key) === '1' || $valueFor($key) === 'yes' || $valueFor($key) === 'true' ? '1' : '')
                    : $valueFor($key),
            ];
        }

        $certificate = ! empty($childData['baptism_certificate']) && is_array($childData['baptism_certificate'])
            ? $childData['baptism_certificate']
            : null;

        $churchBaptised = (string) ($childData['church_baptised'] ?? $childData['child_baptised_other'] ?? $childData['child_daptism_place'] ?? $existingData['church_baptised'] ?? '');
        $churchAddress = (string) ($childData['church_baptised_address'] ?? $childData['child_state_region'] ?? $existingData['church_baptised_address'] ?? '');
        $churchEmail = (string) ($childData['church_baptised_email'] ?? $childData['baptism_church_email'] ?? $existingData['church_baptised_email'] ?? '');
        $baptismDate = (string) ($childData['child_baptism_date'] ?? $childData['child_daptism_date'] ?? $existingData['child_baptism_date'] ?? '');
        $registeredChurch = (string) ($childData['church'] ?? $childData['parish'] ?? $child->church_name ?? $assignedForm?->church_name ?? '');
        $baptisedPlaceLabel = (string) ($childData['child_daptism_place'] ?? $childData['child_baptised_other'] ?? $churchBaptised ?: $registeredChurch);

        return [
            'success' => true,
            'data' => [
                'mode' => 'baptism_cert_only',
                'child_id' => $child->id,
                'child_name' => $child->child_name ?? '',
                'sacrament_type' => $assignedForm->sacrament_type ?? $child->sacrament_type ?? '',
                'church_name' => $assignedForm->church_name ?? $registeredChurch,
                'baptised_church_label' => $baptisedPlaceLabel,
                'church_baptised' => $churchBaptised,
                'church_baptised_address' => $churchAddress,
                'church_baptised_email' => $churchEmail,
                'child_baptism_date' => $baptismDate,
                'fields' => $fields,
                'is_other_baptism' => $isOther,
                'place_label' => $isOther ? $other : $place,
                'hid_child_baptism' => $valueFor('hid_child_baptism') === '1'
                    || $valueFor('hid_child_baptism') === 'yes'
                    || $valueFor('hid_child_baptism') === 'true',
                'baptism_certificate' => $certificate,
                'already_submitted' => false,
            ],
        ];
    }

    /**
     * Heuristic: place is "Other", or a free-text other-name was recorded for the place.
     */
    private function isOtherBaptismPlace(string $place, string $other): bool
    {
        if (strtolower(trim($place)) === 'other') {
            return true;
        }

        return $other !== '' && strcasecmp(trim($other), trim($place)) === 0;
    }

    /**
     * Save/submit the certificate re-entry form (mode=baptism_cert_only).
     *
     * Submit (status=3): merge fields into child_data, store the cert object,
     * mark external/assigned forms completed, and move SENT|RESENT → COMPLETED
     * silently (audits only, no ChildStatusChanged / no ETMPL 006).
     * Keeps baptism_cert_verify_status='rejected' until admin re-approves.
     */
    private function storeCertOnly(Request $request, Child $child, ExternalForm $externalForm, int $childId): JsonResponse
    {
        $formData = $request->form_data;
        $isSubmit = (int) $request->status === 3;
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $churchName = trim((string) ($formData['church_baptised'] ?? $childData['church_baptised'] ?? $childData['child_baptised_other'] ?? $childData['child_daptism_place'] ?? ''));
        $churchAddress = trim((string) ($formData['church_baptised_address'] ?? $childData['church_baptised_address'] ?? $childData['child_state_region'] ?? ''));
        $churchEmail = trim((string) ($formData['church_baptised_email'] ?? $childData['church_baptised_email'] ?? $childData['baptism_church_email'] ?? ''));
        $date = trim((string) ($formData['child_baptism_date'] ?? $childData['child_baptism_date'] ?? $childData['child_daptism_date'] ?? ''));
        $hid = ! empty($formData['hid_child_baptism']) || ! empty($childData['hid_child_baptism']);
        $certificate = $formData['baptism_certificate'] ?? null;

        if ($isSubmit) {
            if (! $hid && empty($certificate) && empty($childData['baptism_certificate'])) {
                return $this->certValidationError('Please upload baptism certificate');
            }
            if ($churchEmail !== '' && ! filter_var($churchEmail, FILTER_VALIDATE_EMAIL)) {
                return $this->certValidationError('Please enter valid email address');
            }
        }

        // Save both sets of keys for complete compatibility
        $childData['church_baptised'] = $churchName;
        $childData['church_baptised_address'] = $churchAddress;
        $childData['church_baptised_email'] = $churchEmail;
        $childData['child_baptism_date'] = $date;

        $childData['child_daptism_place'] = $formData['child_daptism_place'] ?? $churchName;
        $childData['child_baptised_other'] = $formData['child_baptised_other'] ?? $churchName;
        $childData['child_state_region'] = $churchAddress;
        $childData['baptism_church_email'] = $churchEmail;
        $childData['child_daptism_date'] = $date;
        $childData['hid_child_baptism'] = $hid ? '1' : '';

        if (! empty($formData['baptism_certificate']) && is_array($formData['baptism_certificate'])) {
            $childData['baptism_certificate'] = $formData['baptism_certificate'];
            $childData['baptism_certificate_file'] = $formData['baptism_certificate']['name'] ?? 'certificate';
        }

        if ($isSubmit && in_array($child->status, [ChildStatus::Sent->value, ChildStatus::Resent->value], true)) {
            $childData['baptism_cert_reentry_submitted_at'] = now()->toIso8601String();
        }

        // External form_data: same fields but strip base64 to keep the row light.
        $externalFormData = is_array($externalForm->form_data) ? $externalForm->form_data : [];
        $certKeys = [
            'church_baptised',
            'church_baptised_address',
            'church_baptised_email',
            'child_baptism_date',
            'child_daptism_place',
            'child_baptised_other',
            'child_state_region',
            'baptism_church_email',
            'hid_child_baptism',
        ];
        foreach ($certKeys as $key) {
            if (array_key_exists($key, $formData)) {
                $externalFormData[$key] = $formData[$key];
            }
        }
        if (! empty($formData['baptism_certificate']) && is_array($formData['baptism_certificate'])) {
            $externalFormData['baptism_certificate'] = [
                'name' => $formData['baptism_certificate']['name'] ?? null,
                'size' => $formData['baptism_certificate']['size'] ?? null,
                'type' => $formData['baptism_certificate']['type'] ?? null,
            ];
        }
        $externalFormData['mode'] = 'baptism_cert_only';

        $lockData = [
            'form_data' => $externalFormData,
            'status' => 2, // Save as draft until main DB sync succeeds
        ];

        $updateSuccess = $externalForm->lockedUpdate($lockData);
        if (! $updateSuccess) {
            Log::warning('Concurrent edit detected for cert-only external form', [
                'external_form_id' => $externalForm->id,
                'child_id' => $childId,
            ]);

            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __('Form was modified by another session. Please reload and try again.'),
                'conflict' => true,
            ], 409);
        }

        if (! $isSubmit) {
            return ApiResponse::send(200, null, 'Draft saved successfully.');
        }

        // Main DB write (audits fire via ChildObserver::updated — no event dispatch).
        $child->child_data = $childData;
        $child->completed_at = $child->completed_at ?? now();
        if (in_array($child->status, [ChildStatus::Sent->value, ChildStatus::Resent->value], true)) {
            $child->status = ChildStatus::Completed->value;
        }
        Child::syncCertificatesFromPayload($child, $formData, $request, false);
        $child->save();

        // Only mark external form as submitted AFTER main DB write succeeds
        $externalForm->refresh();
        $externalForm->lockedUpdate(['status' => 3]);

        // Re-entry counts as form completion — close the assigned form too.
        $assignedForm = AssignedForm::findByExternalFormId($externalForm->id, $childId);
        if ($assignedForm) {
            $assignedForm->markCompleted();
        }

        // Send "Baptism Certificate Received" email (ETMPL 185) after cert re-entry submission
        try {
            EmailService::sendBaptismCertReceivedEmail($child);
        } catch (\Exception $e) {
            Log::warning('Failed to send baptism cert received email', [
                'child_id' => $childId,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('storeCertOnly: certificate re-entry submitted', [
            'child_id' => $childId,
            'external_form_id' => $externalForm->id,
            'status' => $child->status,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Form submitted successfully. Thank you!',
        ]);
    }

    private function certValidationError(string $message): JsonResponse
    {
        return ApiResponse::send(422, null, $message);
    }

    /**
     * Sync submitted form data back to main DB.
     * Uses saga pattern: write to main DB first, then mark external as completed.
     * No changeDB() needed — models route to their own connections.
     */
    private function syncToMainDb(ExternalForm $externalForm, int $childId, array $formData): bool
    {
        try {
            $assignedForm = AssignedForm::findByExternalFormId($externalForm->id, $childId);

            if (! $assignedForm) {
                Log::error('syncToMainDb: AssignedForm not found', [
                    'external_form_id' => $externalForm->id,
                    'child_id' => $childId,
                ]);

                return false;
            }

            $config = ExternalFormConfig::find($assignedForm->external_form_config_id);

            $child = Child::find($childId);
            if (! $child) {
                Log::error('syncToMainDb: Child not found', ['child_id' => $childId]);

                return false;
            }

            // Merge form_data into child_data for child_data-sourced fields
            $childData = is_array($child->child_data) ? $child->child_data : [];

            if ($config) {
                foreach ($config->fields as $field) {
                    $key = $field['key'];
                    $source = $field['source'] ?? 'child_data';
                    if ($source === 'child_data' && isset($formData[$key])) {
                        $childData[$key] = $formData[$key];
                    }
                }
            } else {
                // No config: only sync fields explicitly marked as child_data source
                // This prevents overwriting main-DB fields with external-form draft data
                Log::warning('syncToMainDb: No config found, skipping sync to prevent data corruption', [
                    'external_form_id' => $externalForm->id,
                    'child_id' => $childId,
                ]);

                return false;
            }

            // Step 1: Write to main DB (more critical operation)
            $targetStatus = ChildStatus::resolveSubmissionStatus($childData, $child->churches_id, $child->sacrament_type);
            if (in_array($child->status, [ChildStatus::Sent->value, ChildStatus::Resent->value], true)) {
                $targetStatus = ChildStatus::Completed->value;
            }
            // Re-submission after an admin cert rejection: mark the re-entry so
            // ChildStatus::resolveCompletedTemplate() resolves ETMPL 185 instead
            // of a fresh submission confirmation.
            if ($targetStatus === ChildStatus::Completed->value
                && ! empty($childData['baptism_cert_rejected_at'])) {
                $childData['baptism_cert_reentry_submitted_at'] = now()->toIso8601String();
            }
            $updatePayload = ['child_data' => $childData];
            // APPROVED is terminal; NOT_SENT means "nothing to move to yet".
            // Anything else (e.g. SENT/RESENT -> COMPLETED after a cert query) is written.
            if ($child->status !== ChildStatus::Approved->value
                && $targetStatus !== ChildStatus::NotSent->value) {
                $updatePayload['status'] = $targetStatus;
                if ($targetStatus === ChildStatus::Approved->value && ! $child->approved_at) {
                    $updatePayload['approved_at'] = now();
                }
            }
            if (! $child->completed_at) {
                $updatePayload['completed_at'] = now();
            }
            $oldStatus = $child->status;
            $child->update($updatePayload);

            // Submission confirmation (ETMPL 185 for cert re-entry, or ETMPL 006/009/184 by parish) —
            // send only; the status above is already written.
            try {
                event(new ChildStatusChanged($child, $oldStatus, ChildStatus::Completed->value, updateStatus: false));
            } catch (\Exception $e) {
                Log::warning('Confirmation dispatch failed after external form sync', [
                    'child_id' => $childId,
                    'error' => $e->getMessage(),
                ]);
            }

            // Step 2: Mark assigned form as completed in external DB
            $assignedForm->markCompleted();

            Log::info('syncToMainDb: Successfully synced form data', [
                'external_form_id' => $externalForm->id,
                'child_id' => $childId,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('syncToMainDb failed', [
                'error' => $e->getMessage(),
                'external_form_id' => $externalForm->id,
                'child_id' => $childId,
            ]);

            return false;
        }
    }
}
