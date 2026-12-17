<?php

namespace App\Http\Controllers\Public;

use App\Enums\ChildStatus;
use App\Enums\ContributionStatus;
use App\Enums\EnrolmentFormStatus;
use App\Events\Child\ChildStatusChanged;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Http\Controllers\Controller;
use App\Jobs\Sync\NotifyRegistrationSyncFailure;
use App\Models\Child\Child;
use App\Models\ExternalForm\ExternalForm;
use App\Models\Settings\SchoolList;
use App\Models\System\Church;
use App\Services\Payment\PaymentLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class RegistrationController extends Controller
{
    public function __get($name)
    {
        return match ($name) {
            'linkService' => app(PaymentLinkService::class),
            default => null,
        };
    }

    public function show(Request $request, Child $child): JsonResponse
    {
        if (! $child->exists) {
            return response()->json([
                'success' => false,
                'message' => 'Registration not found',
            ], 404);
        }

        if ($child->status === ChildStatus::Completed->value) {
            return response()->json([
                'success' => true,
                'status' => ChildStatus::Completed->value,
                'application_status_id' => $child->application_status_id,
                'child' => $child,
                'message' => 'This registration has already been completed.',
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => $child->status,
            'application_status_id' => $child->application_status_id,
            'child' => $child,
        ]);
    }

    public function showByUuid(Request $request, ?string $uuid = null): JsonResponse
    {
        $requestedUuid = $uuid ?? $request->route('uuid') ?? $request->input('uuid') ?? $request->query('uuid');
        $token = $request->bearerToken()
            ?? $request->input('continuation_token')
            ?? $request->input('token')
            ?? $request->query('continuation_token')
            ?? $request->query('token');

        if ($requestedUuid !== null && ! Str::isUuid($requestedUuid)) {
            return response()->json([
                'success' => false,
                'message' => 'Valid continuation token is required.',
            ], 401);
        }

        $verifiedUuid = Token::verifyContinuation($token, $requestedUuid);
        if (! $verifiedUuid || ! Str::isUuid($verifiedUuid)) {
            return response()->json([
                'success' => false,
                'message' => 'Valid continuation token is required.',
            ], 401);
        }

        $child = Child::where('uuid', $verifiedUuid)->first();

        if (! $child) {
            return response()->json([
                'success' => false,
                'message' => 'Registration not found',
            ], 404);
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $sanitizedData = Arr::except($childData, [
            'payment_status',
            'has_paid',
            'fee_waiver',
            'waived_amount',
            'notes',
            'internal_notes',
        ]);

        return response()->json([
            'success' => true,
            'status' => $child->status,
            'application_status_id' => $child->application_status_id,
            'child' => [
                'id' => $child->id,
                'uuid' => $child->uuid,
                // F-004: churches_id omitted from public response to prevent tenant enumeration
                'status' => $child->status,
                'application_status_id' => $child->application_status_id,
                'sacrament_type' => $child->sacrament_type,
                'child_data' => $sanitizedData,
            ],
        ]);
    }

    /**
     * POST /api/v1/public/child/store
     *
     * Create a new child record from public registration form.
     * If UUID is provided, update existing child (form continuation).
     * No authentication required.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Common::validator($request, [
            'child_data' => 'required|array',
            'child_data.candidate_first_name' => 'nullable|string|max:255',
            'child_data.child_firstname' => 'nullable|string|max:255',
            'child_data.candidate_last_name' => 'nullable|string|max:255',
            'child_data.child_surname' => 'nullable|string|max:255',
            'child_data.parent_first_name' => 'nullable|string|max:255',
            'child_data.parent_last_name' => 'nullable|string|max:255',
            'child_data.father_firstname' => 'nullable|string|max:255',
            'child_data.father_surname' => 'nullable|string|max:255',
            'child_data.mother_firstname' => 'nullable|string|max:255',
            'child_data.mother_surname' => 'nullable|string|max:255',
            'child_data.email_id' => 'nullable|string|max:255',
            'child_data.parent_email' => 'nullable|string|max:255',
            'child_data.moile_no' => 'nullable|string|max:20',
            'child_data.mobile_number' => 'nullable|string|max:20',
            'child_data.parent_mobile' => 'nullable|string|max:20',
            'child_data.sacrament_type' => 'nullable|string|max:100',
            'child_data.parish' => 'nullable|string|max:255',
            'child_data.church' => 'nullable|string|max:255',
            'uuid' => 'nullable|string|uuid',
            'continuation_token' => 'nullable|string|max:512',
            'sacrament_type' => 'nullable|string|max:100',
            'registration_type' => 'nullable|string|max:255',
            'registration_form_id' => 'nullable|string|max:50',
            'course_id' => 'nullable|string|max:100',
            'parish' => 'nullable|string|max:255',
            'church' => 'nullable|string|max:255',
            'churches_id' => 'prohibited',
            'status' => 'nullable|string|max:50',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $childData = $request->input('child_data') ?? [];
        if (! is_array($childData)) {
            $childData = [];
        }

        // Strip untrusted financial and status fields from client-supplied child_data
        $childData = Arr::except($childData, [
            'registration_fees',
            'invoice_amount',
            'waived_amount',
            'fee_waiver',
            'payment_status',
            'has_paid',
        ]);

        // Normalize field keys for cross-compatibility
        $childData = $this->normalizeChildData($childData, $request->input('church') ?? '');

        $uuid = $request->input('uuid');
        $continuationToken = $request->input('continuation_token') ?? $request->bearerToken();
        $verifiedUuid = null;

        // Form continuation requires a valid scoped continuation token matching the target child
        if ($uuid || $continuationToken) {
            $verifiedUuid = Token::verifyContinuation($continuationToken, $uuid);
            if (! $verifiedUuid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired continuation token.',
                ], 401);
            }
        }

        $sacramentType = $request->input('sacrament_type')
            ?: ($childData['sacrament_type'] ?? '')
            ?: ($request->input('registration_type') ?? '')
            ?: ($childData['registration_type'] ?? '')
            ?: 'First Holy Communion';

        // Inject sacrament_type into child_data for observer
        $registrationType = $request->input('registration_type') ?? ($childData['registration_type'] ?? ($sacramentType.' Registration'));
        $registrationFormId = $request->input('registration_form_id')
            ?? $childData['registration_form_id']
            ?? $this->registrationFormId($request->input('parish'), $sacramentType);
        $courseId = $request->input('course_id')
            ?? $childData['course_id']
            ?? ($sacramentType === 'Confirmation' ? 'confirmation' : 'first_holy_communion');
        $registrationUuid = $verifiedUuid ?: (string) Str::uuid();

        $extraChildData = [
            'sacrament_type' => $sacramentType,
            'registration_type' => $registrationType,
            'registration_form_id' => $registrationFormId,
            'course_id' => $courseId,
            'registration_uuid' => $registrationUuid,
        ];

        $resolvedChurch = Church::resolveChurch(
            // F-003: churches_id from request body is prohibited; resolve by parish name or church name only.
            $childData['parish'] ?? null,
            $request->input('parish'),
            $childData['church'] ?? null,
            $request->input('church'),
            $childData['baptised_parish'] ?? null
        );
        if ($resolvedChurch) {
            $extraChildData['churches_id'] = $resolvedChurch->id;
        }

        // Resolve school and fees from SchoolList (database source of truth)
        $school = SchoolList::resolveSchool(
            $childData['school'] ?? $childData['school_name'] ?? $childData['child_school'] ?? $childData['church'] ?? $request->input('church'),
            $resolvedChurch?->id ?? $childData['churches_id'] ?? null
        );
        if ($school) {
            $schoolFee = (float) $school->registration_fees;
            $extraChildData['school_id'] = $school->id;
            $extraChildData['school_name'] = $school->name;
            $extraChildData['registration_fees'] = $schoolFee;
            $extraChildData['invoice_amount'] = $schoolFee;
        }

        $childData = array_merge($childData, $extraChildData);

        if ($verifiedUuid) {
            $existingChild = Child::where('uuid', $verifiedUuid)->first();
            if (! $existingChild) {
                return response()->json([
                    'success' => false,
                    'message' => 'Registration not found.',
                ], 404);
            }

            $updateRequest = new Request(array_merge($request->all(), [
                'child_data' => $childData,
            ]), [], [], [], $request->allFiles());

            return $this->update($updateRequest, $existingChild);
        }

        // Duplicate check via Child model (for new registrations)
        $duplicate = Child::findDuplicate($childData);
        if ($duplicate) {
            return response()->json([
                'success' => false,
                'duplicate' => true,
                'message' => 'A registration for this child already exists. Please use your continuation link to update it.',
            ], 409);
        }

        // Save immutable external form snapshot on mysql_external first so sync-failure
        // recovery still has the submission payload if the primary transaction rolls back.
        try {
            $externalForm = ExternalForm::create([
                'child_id' => 0,
                'form_data' => array_merge($childData, [
                    '_registration_uuid' => $registrationUuid,
                    '_church_id' => $resolvedChurch?->id,
                    '_sacrament_type' => $sacramentType,
                    '_registration_form_id' => $registrationFormId,
                    '_course_id' => $courseId,
                ]),
                'status' => 3,
            ]);

            // Wrap primary registration DB writes in a transaction; ChildObserver::created()
            // defers outbound notification events until after DB::commit().
            DB::beginTransaction();
            $church = Church::resolveChurch(
                // F-003: churches_id from request body is prohibited; resolve by parish name or church name only.
                $childData['parish'] ?? null,
                $request->input('parish'),
                $childData['church'] ?? null,
                $request->input('church'),
                $childData['baptised_parish'] ?? null
            );

            $churchId = $church?->id;
            $targetStatus = ChildStatus::resolveSubmissionStatus($childData, $churchId, $sacramentType);
            $isCompleted = ! empty($childData['commitment_agreed']) || ! empty($childData['parent_signature']) || $request->input('status') === ChildStatus::Completed->value;

            // Set contribution status and payment deadline based on payment_choice
            $paymentChoice = $childData['payment_choice'] ?? $childData['volunter_contribute'] ?? $childData['voluntary_contribute'] ?? '';
            $paymentChoiceLower = strtolower(trim((string) $paymentChoice));
            $contributionStatus = ContributionStatus::Skipped->value;
            $enrolmentFormStatus = null;
            if (in_array($paymentChoiceLower, ['now', 'pay now'])) {
                $contributionStatus = ContributionStatus::Pending->value;
            } elseif (in_array($paymentChoiceLower, ['later', 'pay later', 'no'])) {
                $contributionStatus = ContributionStatus::Scheduled->value;
                // Pay Later enters the Enrolment Form workflow at Not Sent.
                $enrolmentFormStatus = EnrolmentFormStatus::NotSent->value;
            }

            $resolvedStatus = ($targetStatus === ChildStatus::Approved->value || $isCompleted)
                ? $targetStatus
                : ChildStatus::NotSent->value;

            $attributes = [
                'uuid' => $registrationUuid,
                'child_data' => $childData,
                'sacrament_type' => $sacramentType,
                'email_type' => strtolower($sacramentType),
                'application_status_id' => ChildStatus::masterIdFor($resolvedStatus),
                'status' => $resolvedStatus,
                // store() runs on final submit: the registration form is complete here.
                // Tray Entire tab filters on this.
                'completed_at' => now(),
                'contribution_status' => $contributionStatus,
            ];
            if ($churchId !== null) {
                $attributes['churches_id'] = $churchId;
            }
            if ($targetStatus === ChildStatus::Approved->value) {
                $attributes['approved_at'] = now();
            }
            if ($enrolmentFormStatus !== null) {
                $attributes['enrolment_form_status'] = $enrolmentFormStatus;
            }

            $child = (new Child)->forceFill($attributes);
            $child->save();
            Child::syncCertificatesFromPayload($child, $childData, $request);

            DB::commit();

            // ChildObserver::created() fires:
            //   1. Sets status = NOT_SENT (if empty)
            //   2. Generates UUID
            //   3. Fires ChildStatusChanged event → sends registration email

            $paymentToken = null;
            if (in_array($paymentChoiceLower, ['now', 'pay now'])) {
                try {
                    $paymentToken = $this->linkService->generateToken($child->id, $child->churches_id ?? 1);
                } catch (\Throwable $e) {
                    Log::warning('Failed to generate payment token on child store: '.$e->getMessage());
                }
            }

            return response()->json([
                'success' => true,
                'child' => $child,
                'child_id' => $child->id,
                'uuid' => $child->uuid,
                'registration_form_id' => $registrationFormId,
                'course_id' => $courseId,
                'status' => $child->status,
                'continuation_token' => Token::encodeContinuation($child->uuid),
                'pdf_url' => URL::temporarySignedRoute('public.child.pdf', now()->addHours(24), ['uuid' => $child->uuid, 'download' => 1]),
                'payment_token' => $paymentToken,
                'payment_url' => $paymentToken
                    ? "/contribution?token={$paymentToken}"
                    : "/contribution/verify?child_id={$child->id}&uuid={$child->uuid}",
                'message' => 'Registration submitted successfully.',
            ], 201);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error('Failed to create child record after external snapshot saved', [
                'registration_uuid' => $registrationUuid,
                'external_form_id' => $externalForm->id ?? null,
                'error' => $e->getMessage(),
            ]);

            // Notify admin of sync failure
            if (isset($externalForm)) {
                NotifyRegistrationSyncFailure::dispatch($externalForm, $e->getMessage(), $childData);
            }

            return response()->json([
                'success' => false,
                'message' => 'Registration could not be completed. Your submission has been saved and our team will process it shortly.',
            ], 503);
        }
    }

    public function update(Request $request, Child $child): JsonResponse
    {
        if (! $child->exists) {
            return response()->json([
                'success' => false,
                'message' => 'Registration not found',
            ], 404);
        }

        // Allow data updates even if COMPLETED (form continuation)
        // Only block if trying to change status from COMPLETED to something else
        $isContinuation = $child->status === ChildStatus::Completed->value;

        if (! $isContinuation && $child->status === ChildStatus::Completed->value) {
            return response()->json([
                'success' => false,
                'status' => ChildStatus::Completed->value,
                'child' => $child,
                'message' => 'This registration has already been completed.',
            ], 400);
        }

        DB::beginTransaction();

        try {
            $childData = $request->input('child_data');
            if (! is_array($childData)) {
                $childData = $request->except(['ref_no', 'custom_fields']);
            }

            $customFields = $request->input('custom_fields', []);
            if (! empty($customFields) && is_array($customFields)) {
                $childData = array_merge($childData, $customFields);
            }

            $currentData = is_array($child->child_data) ? $child->child_data : (is_string($child->child_data) ? json_decode($child->child_data, true) : []) ?? [];
            $childData['submitted_at'] = now()->toIso8601String();
            $childData['school'] = $childData['school'] ?? $childData['school_name'] ?? $childData['child_school'] ?? $childData['church'] ?? $request->input('church') ?? ($currentData['school'] ?? $currentData['church'] ?? '');
            $childData['school_name'] = $childData['school_name'] ?? $childData['school'];
            $childData['child_school'] = $childData['child_school'] ?? $childData['school'];
            // Resolve churches_id if not yet assigned
            if (! $child->churches_id) {
                $church = Church::resolveChurch(
                    // F-003: churches_id from request body is prohibited; resolve by parish name or church name only.
                    $childData['parish'] ?? null,
                    $request->input('parish'),
                    $childData['church'] ?? null,
                    $request->input('church'),
                    $childData['baptised_parish'] ?? null
                );
                if ($church) {
                    $child->churches_id = $church->id;
                }
            }

            // Resolve school and fees from SchoolList
            $school = SchoolList::resolveSchool(
                $childData['school'] ?? $childData['school_name'] ?? $childData['child_school'] ?? $childData['church'] ?? null,
                $child->churches_id
            );
            if ($school) {
                $childData['school_id'] = $school->id;
                $childData['school_name'] = $school->name;
                $schoolFee = (float) $school->registration_fees;
                if ($schoolFee > 0) {
                    $childData['registration_fees'] = $schoolFee;
                    $childData['invoice_amount'] = $schoolFee;
                }
            }

            $child->child_data = array_merge($currentData, $childData);

            if (! $child->sacrament_type && ! empty($childData['sacrament_type'])) {
                $child->sacrament_type = $childData['sacrament_type'];
            }

            $oldStatus = $child->status;
            $targetStatus = ChildStatus::resolveSubmissionStatus($child->child_data, $child->churches_id, $child->sacrament_type);
            if (in_array($oldStatus, [ChildStatus::Sent->value, ChildStatus::Resent->value], true)) {
                $targetStatus = ChildStatus::Completed->value;
            }
            // Approved is terminal: a parent edit must not send the record back to Entire.
            if ($oldStatus === ChildStatus::Approved->value) {
                $targetStatus = ChildStatus::Approved->value;
            }
            $child->application_status_id = ChildStatus::masterIdFor($targetStatus);
            $child->status = $targetStatus;
            if (! $child->completed_at) {
                $child->completed_at = now();
            }
            if ($targetStatus === ChildStatus::Approved->value && ! $child->approved_at) {
                $child->approved_at = now();
            }

            // Set contribution status and payment deadline based on payment_choice (single save)
            $childDataArr = is_array($child->child_data) ? $child->child_data : [];
            $paymentChoice = $childDataArr['payment_choice'] ?? $childDataArr['volunter_contribute'] ?? $childDataArr['voluntary_contribute'] ?? '';
            $paymentChoiceLower = strtolower(trim((string) $paymentChoice));
            $parish = $childDataArr['church'] ?? $childDataArr['parish'] ?? '';

            if ($paymentChoiceLower === 'now' || $paymentChoiceLower === 'pay now') {
                $child->contribution_status = ContributionStatus::Pending->value;
            } elseif (in_array($paymentChoiceLower, ['later', 'pay later', 'no'])) {
                $child->contribution_status = ContributionStatus::Scheduled->value;
                // Enter the Enrolment Form workflow — only if not already in it
                // (never resets an existing SENT/COMPLETED state).
                if ($child->enrolment_form_status === null) {
                    $child->enrolment_form_status = EnrolmentFormStatus::NotSent->value;
                }
            } else {
                $child->contribution_status = ContributionStatus::Skipped->value;
            }

            $child->save();
            Child::syncCertificatesFromPayload($child, $childData, $request);

            DB::commit();

            Log::info('Registration completed via public API', [
                'child_id' => $child->id,
                'status' => $targetStatus,
            ]);

            // Fire status changed event only if status actually changed
            if ($oldStatus !== $targetStatus) {
                try {
                    event(new ChildStatusChanged($child, $oldStatus, $targetStatus));
                } catch (\Exception $e) {
                    Log::warning('Failed to dispatch ChildStatusChanged event', [
                        'child_id' => $child->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'status' => $child->status,
                'child' => $child,
                'uuid' => $child->uuid,
                'child_id' => $child->id,
                'pdf_url' => URL::temporarySignedRoute('public.child.pdf', now()->addHours(24), ['uuid' => $child->uuid, 'download' => 1]),
                'message' => $isContinuation ? 'Registration updated successfully.' : 'Registration completed successfully.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update registration', [
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to complete registration update. Please try again.',
            ], 500);
        }
    }

    private function registrationFormId(?string $parish, string $sacramentType): string
    {
        $parishKey = strtolower((string) $parish);
        $isConfirmation = strtolower($sacramentType) === 'confirmation';

        return match (true) {
            str_contains($parishKey, 'st. peter') => $isConfirmation ? 'Form 5' : 'Form 4',
            str_contains($parishKey, 'st. fergal') => $isConfirmation ? 'Form 7' : 'Form 6',
            str_contains($parishKey, 'holy redeemer') => $isConfirmation ? 'Form 9' : 'Form 8',
            default => $isConfirmation ? 'Form 2' : 'Form 1',
        };
    }

    /**
     * Normalize child_data alias keys for cross-compatibility.
     */
    private function normalizeChildData(array $childData, mixed $fallbackChurch): array
    {
        $aliasGroups = [
            'candidate_first_name' => ['candidate_first_name', 'child_firstname'],
            'child_firstname' => ['child_firstname', 'candidate_first_name'],
            'candidate_last_name' => ['candidate_last_name', 'child_surname'],
            'child_surname' => ['child_surname', 'candidate_last_name'],
            'candidate_surname' => ['candidate_surname', 'candidate_last_name'],
            'father_first_name' => ['father_first_name', 'father_firstname', 'parent_first_name'],
            'father_firstname' => ['father_firstname', 'father_first_name'],
            'father_last_name' => ['father_last_name', 'father_surname', 'parent_last_name', 'parent_surname'],
            'father_surname' => ['father_surname', 'father_last_name'],
            'mother_first_name' => ['mother_first_name', 'mother_firstname'],
            'mother_firstname' => ['mother_firstname', 'mother_first_name'],
            'mother_last_name' => ['mother_last_name', 'mother_surname'],
            'mother_surname' => ['mother_surname', 'mother_last_name'],
            'parent_first_name' => ['parent_first_name', 'father_first_name', 'mother_first_name'],
            'parent_last_name' => ['parent_last_name', 'father_last_name', 'mother_last_name'],
            'email_id' => ['email_id', 'email_address', 'parent_email', 'email'],
            'email_address' => ['email_address', 'email_id'],
            'moile_no' => ['moile_no', 'mobile_number', 'parent_mobile', 'mobile'],
            'mobile_number' => ['mobile_number', 'moile_no'],
            'child_daptism_date' => ['child_daptism_date', 'child_baptism_date', 'baptism_date'],
            'child_baptism_date' => ['child_baptism_date', 'child_daptism_date'],
            'school' => ['school', 'school_name', 'child_school', 'church'],
            'school_name' => ['school_name', 'school'],
            'child_school' => ['child_school', 'school'],
        ];

        foreach ($aliasGroups as $target => $keys) {
            $val = null;
            foreach ($keys as $k) {
                if (isset($childData[$k])) {
                    $val = $childData[$k];
                    break;
                }
            }
            $childData[$target] = $val ?? ($target === 'school' ? $fallbackChurch : '');
        }

        return $childData;
    }
}
