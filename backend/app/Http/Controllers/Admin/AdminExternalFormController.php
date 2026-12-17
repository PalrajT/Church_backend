<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalForm;
use App\Models\ExternalForm\ExternalFormConfig;
use App\Services\Email\EmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AdminExternalFormController extends Controller
{
    /**
     * POST /api/v1/admin/external-form/generate-link
     */
    public function generateLink(Request $request): JsonResponse
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => 'required|integer|exists:children,id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $churchName = $childData['church'] ?? $childData['parish'] ?? '';
            $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? '';

            if (! $churchName || ! $sacramentType) {
                return ApiResponse::send(203, null, 'Child record is missing church or sacrament information.');
            }

            // Check if there's already a valid assigned form
            $existing = AssignedForm::where('child_id', $child->id)
                ->where('status', 1) // pending
                ->first();

            if ($existing) {
                $link = $this->buildExternalLink($child->id, $existing->external_form_id);

                return ApiResponse::send(200, [
                    'assigned_form_id' => $existing->id,
                    'link' => $link,
                    'already_exists' => true,
                ], 'A valid link already exists for this child.');
            }

            $assignedForm = AssignedForm::sendExternal($child, $churchName, $sacramentType, '');

            if (! $assignedForm) {
                return ApiResponse::send(203, null, 'Failed to generate external form. Check form configuration.');
            }

            $link = $this->buildExternalLink($child->id, $assignedForm->external_form_id);

            return ApiResponse::send(200, [
                'assigned_form_id' => $assignedForm->id,
                'link' => $link,
                'expires_at' => now()->addDays((int) config('email_templates.external_form.expiry_days', 60))->toIso8601String(),
            ], 'External form link generated successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while generating external form link.');
        }
    }

    /**
     * POST /api/v1/admin/external-form/send-link
     */
    public function sendLink(Request $request): JsonResponse
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => 'required|integer|exists:children,id',
                'email' => 'required|email',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];

            // Find or generate assigned form
            $assignedForm = AssignedForm::where('child_id', $child->id)
                ->where('status', 1) // pending
                ->first();

            if (! $assignedForm) {
                $churchName = $childData['church'] ?? $childData['parish'] ?? '';
                $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? '';
                $assignedForm = AssignedForm::sendExternal($child, $churchName, $sacramentType, '');
            }

            if (! $assignedForm) {
                return ApiResponse::send(203, null, 'Failed to generate external form.');
            }

            $link = $this->buildExternalLink($child->id, $assignedForm->external_form_id);

            // Send email
            try {
                (new EmailService)->sendExternalFormLink(
                    $request->email,
                    $child->child_name,
                    $link,
                    now()->addDays((int) config('email_templates.external_form.expiry_days', 60))->format('d/m/Y')
                );

                return ApiResponse::send(200, null, 'External form link sent to '.$request->email);
            } catch (\Exception $e) {
                Log::error('Failed to send external form link', [
                    'child_id' => $child->id,
                    'error' => $e->getMessage(),
                ]);

                return ApiResponse::send(203, null, 'Failed to send email. Please try again.');
            }
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while sending external form link.');
        }
    }

    /**
     * POST /api/v1/admin/external-form/config
     */
    public function config(Request $request): JsonResponse
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => 'required|integer|exists:children,id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $churchName = $childData['church'] ?? $childData['parish'] ?? '';
            $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? '';

            $config = ExternalFormConfig::getConfig($churchName, $sacramentType);

            if (! $config) {
                return ApiResponse::send(203, null, 'No external form configured for this church/sacrament.');
            }

            $assignedForm = AssignedForm::where('child_id', $child->id)->first();
            $submittedAt = null;
            $formStatus = 'not_sent';
            if ($assignedForm) {
                $formStatus = $assignedForm->status == 2 ? 'submitted' : 'pending';
                $submittedAt = $assignedForm->completed_at?->toIso8601String();
            }

            // Get submitted data from external DB if submitted
            $submittedData = null;
            if ($assignedForm && $assignedForm->external_form_id && $assignedForm->status == 2) {
                $extForm = ExternalForm::find($assignedForm->external_form_id);
                $submittedData = $extForm?->form_data;
            }

            $prefilledFields = collect($config->fields)->map(function ($field) use ($childData, $submittedData) {
                $key = $field['key'];
                $source = $field['source'] ?? 'child_data';

                if ($source === 'external_form' && $submittedData && isset($submittedData[$key])) {
                    $field['value'] = $submittedData[$key];
                } elseif (isset($childData[$key])) {
                    $field['value'] = $childData[$key];
                } else {
                    $field['value'] = $field['default'] ?? '';
                }

                return $field;
            })->toArray();

            return ApiResponse::send(200, [
                'child' => [
                    'id' => $child->id,
                    'child_name' => $child->child_name,
                    'sacrament_type' => $sacramentType,
                    'email' => $childData['email_address'] ?? null,
                    'mobile' => $childData['mobile_number'] ?? null,
                ],
                'fields' => $prefilledFields,
                'form_status' => $formStatus,
                'submitted_at' => $submittedAt,
            ]);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving external form config.');
        }
    }

    /**
     * POST /api/v1/admin/external-form/store
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => 'required|integer|exists:children,id',
                'form_data' => 'required|array',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $childData = is_array($child->child_data) ? $child->child_data : [];
            $churchName = $childData['church'] ?? $childData['parish'] ?? '';
            $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? '';

            $config = ExternalFormConfig::getConfig($churchName, $sacramentType);

            if (! $config) {
                return ApiResponse::send(203, null, 'No external form configured.');
            }

            // Merge edits into child_data
            $mergedData = $childData;
            $changes = [];
            foreach ($config->fields as $field) {
                $key = $field['key'];
                if (isset($request->form_data[$key])) {
                    $oldValue = $childData[$key] ?? null;
                    $newValue = $request->form_data[$key];
                    if ($oldValue !== $newValue) {
                        $changes[$key] = ['old' => $oldValue, 'new' => $newValue];
                    }
                    $mergedData[$key] = $newValue;
                }
            }

            $child->update(['child_data' => $mergedData]);

            Log::info('External form updated by admin', [
                'child_id' => $child->id,
                'changes' => array_keys($changes),
            ]);

            return ApiResponse::send(200, [
                'changes_count' => count($changes),
            ], 'External form data saved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while saving external form data.');
        }
    }

    /**
     * POST /api/v1/admin/external-form/audit-log
     */
    public function auditLog(Request $request): JsonResponse
    {
        try {
            $validator = Common::validator($request, [
                'child_id' => 'required|integer|exists:children,id',
            ]);
            if ($validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $child = Child::find($request->child_id);
            if (! $child) {
                return ApiResponse::send(203, null, 'Child not found.');
            }

            $audits = $child->audits()
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get()
                ->map(function ($audit) {
                    return [
                        'id' => $audit->id,
                        'user' => $audit->user?->name ?? 'System',
                        'event' => $audit->event,
                        'old_values' => $audit->old_values,
                        'new_values' => $audit->new_values,
                        'created_at' => $audit->created_at->toIso8601String(),
                    ];
                });

            return ApiResponse::send(200, $audits);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'An error occurred while retrieving external form audit log.');
        }
    }

    protected function buildExternalLink(int $childId, ?int $externalFormId): string
    {
        $baseUrl = config('email_templates.external_form.frontend_url') ?: config('app.frontend_url', 'http://localhost:3000');
        $expiryDays = (int) config('email_templates.external_form.expiry_days', 60);

        $externalKeyData = [
            'child_id' => $childId,
            'external_form_id' => $externalFormId,
            'expires_at' => now()->addDays($expiryDays)->timestamp,
        ];

        $encryptedKey = Common::encrypt(json_encode($externalKeyData));

        return $baseUrl.'/external/form/'.$encryptedKey;
    }
}
