<?php

namespace App\Models\ExternalForm;

use App\Enums\EmailTemplateRef;
use App\Enums\EnrolmentFormStatus;
use App\Helpers\Common;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalFormConfig;
use App\Models\Settings\QuestionBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EnrolmentForm extends Model
{
    protected $table = 'assigned_forms';

    public static function formOptions()
    {
        $externalForms = ExternalFormConfig::formOptions();

        $dynamicForms = QuestionBuilder::whereNull('deleted_at')
            ->orderBy('id', 'asc')
            ->get(['id', 'name'])
            ->map(fn ($qb) => [
                'form_type' => 'dynamic_forms',
                'form_name' => $qb->name,
                'id' => $qb->id,
            ])
            ->toArray();

        return array_merge($externalForms, $dynamicForms);
    }

    private const TABS = ['not_sent', 'sent', 'completed'];

    public static function formData($request)
    {
        $id = is_object($request) ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null)) : ($request['id'] ?? null);
        $record = $id ? static::find($id) : null;

        return [
            'data' => $record,
            'tabs' => self::TABS,
            'form_options' => static::formOptions(),
            'sacraments' => ['First Holy Communion', 'Confirmation'],
        ];
    }

    public static function index($request)
    {
        $response = null;
        try {
            $tab = (string) $request->input('tab', 'not_sent');
            if (! in_array($tab, self::TABS, true)) {
                $tab = 'not_sent';
            }

            $search = trim(static::searchText($request->input('search', '')));
            $sacramentFilter = trim((string) $request->input('sacrament_type', ''));
            $schoolFilter = trim((string) $request->input('school', ''));
            $teacherFilter = trim((string) $request->input('teacher', ''));
            $parentsGroupFilter = strtolower(trim((string) $request->input('parents_group', '')));
            $formType = trim((string) $request->input('form_type', ''));
            $formName = trim((string) $request->input('form_name', ''));
            $volunteerFilter = strtolower(trim((string) $request->input('volunter_contribute', '')));
            $page = max(1, (int) $request->input('page', 1));
            $limit = min(max(1, (int) $request->input('limit', 15)), 100);

            // Resolve config IDs matching external form filter
            $configIds = null;
            if ($formType === 'forms' || ($formType === '' && $formName !== '')) {
                $configQuery = ExternalFormConfig::query();
                $configQuery->where('form_type', 'forms');
                if ($formName !== '') {
                    if (in_array(strtolower($formName), ['voluntary contribution', 'voluntary contributions'])) {
                        $configQuery->whereIn('form_name', ['Voluntary Contribution', 'Voluntary Contributions']);
                    } else {
                        $configQuery->where('form_name', $formName);
                    }
                }
                $configIds = $configQuery->pluck('id')->all();
            }

            // Registrations where user selects Pay Later live in the enrolment form workflow.
            $children = Child::select([
                'children.id', 'children.child_data',
                'children.status', 'children.application_status_id', 'children.sacrament_type',
                'children.enrolment_form_status', 'children.created_at',
                'children.sent_at', 'children.contribution_status',
            ])
                ->whereNull('deleted_at')
                ->where('status', '!=', 'REJECTED')
                ->get()
                ->filter(function ($child) {
                    if ($child->enrolment_form_status !== null) {
                        return true;
                    }
                    if ($child->contribution_status === 'scheduled') {
                        return true;
                    }
                    $data = is_array($child->child_data) ? $child->child_data : [];
                    $choice = strtolower(trim((string) ($data['payment_choice'] ?? $data['volunter_contribute'] ?? $data['voluntary_contribute'] ?? '')));

                    return in_array($choice, ['later', 'pay later', 'no'], true);
                });

            // Latest assigned form per child (cross-DB: hydrate separately).
            $assignedByChild = [];
            $assignedQuery = AssignedForm::whereIn(
                'child_id',
                $children->pluck('id')->all()
            );
            // If filtering by config, only fetch assigned forms for those configs
            if ($configIds !== null) {
                $assignedQuery->whereIn('external_form_config_id', $configIds);
            }
            $assignedForms = $assignedQuery->orderByDesc('id')->get();
            foreach ($assignedForms as $assigned) {
                if (! isset($assignedByChild[$assigned->child_id])) {
                    $assignedByChild[$assigned->child_id] = $assigned;
                }
            }

            // Latest completed receipts per child (main DB): any receipt drives
            // the completed date, voluntary ones drive the contribution column.
            $receiptByChild = [];
            $voluntaryReceiptByChild = [];
            $receipts = Receipt::whereIn('child_id', $children->pluck('id')->all())
                ->where('status', 'completed')
                ->orderByDesc('id')
                ->get();
            foreach ($receipts as $receipt) {
                if ($receipt->payment_type !== 'fee_waiver' && strtolower($receipt->payment_method ?? '') !== 'fee waiver') {
                    $receiptByChild[$receipt->child_id] ??= $receipt;
                }
                if ($receipt->is_voluntary || $receipt->payment_type === 'voluntary_contribution') {
                    $voluntaryReceiptByChild[$receipt->child_id] ??= $receipt;
                }
            }

            $counts = ['not_sent' => 0, 'sent' => 0, 'completed' => 0];
            $rows = [];

            foreach ($children as $child) {
                $statusEnum = EnrolmentFormStatus::tryFromValue($child->enrolment_form_status);

                $assigned = $assignedByChild[$child->id] ?? null;
                $completedReceipt = $receiptByChild[$child->id] ?? null;

                // Determine tab placement based on actual lifecycle conditions:
                // 1. Completed: completed parent payment receipt exists, OR assigned form completed,
                //    OR enrolment_form_status is COMPLETED
                // 2. Sent: enrolment link / form email sent to parent (assigned form sent, or sent_at exists,
                //    or enrolment_form_status is SENT)
                // 3. Not Sent: Pay Later registration submitted, not yet sent, not yet completed
                $isCompleted = ($statusEnum === EnrolmentFormStatus::Completed)
                    || ($completedReceipt !== null)
                    || ($assigned && ((int) $assigned->status === 2 || $assigned->completed_at !== null));

                $isSent = ! $isCompleted && (
                    ($statusEnum === EnrolmentFormStatus::Sent)
                    || ($child->sent_at !== null)
                    || ($assigned && ($assigned->sent_at !== null || (int) $assigned->status === 1))
                );

                if ($isCompleted) {
                    $childTab = 'completed';
                    $status = EnrolmentFormStatus::Completed;
                } elseif ($isSent) {
                    $childTab = 'sent';
                    $status = EnrolmentFormStatus::Sent;
                } else {
                    $childTab = 'not_sent';
                    $status = EnrolmentFormStatus::NotSent;
                }

                // Keep database column synchronized if lagging behind real lifecycle condition
                if ($child->enrolment_form_status !== $status->value) {
                    $child->enrolment_form_status = $status->value;
                    $child->saveQuietly();
                }

                $data = is_array($child->child_data) ? $child->child_data : [];
                $sacrament = (string) ($data['sacrament_type'] ?? $child->sacrament_type ?? '');

                if ($sacramentFilter !== '' && strcasecmp($sacrament, $sacramentFilter) !== 0) {
                    continue;
                }

                // More filter: school
                if ($schoolFilter !== '') {
                    $school = (string) ($data['school'] ?? $data['school_name'] ?? $data['child_school'] ?? $data['church'] ?? '');
                    if (strcasecmp($school, $schoolFilter) !== 0) {
                        continue;
                    }
                }

                // More filter: teacher
                if ($teacherFilter !== '') {
                    $teacher = strtolower(trim((string) ($data['child_teacher']
                        ?? $data['teacher_name']
                        ?? $data['teacher']
                        ?? $data['teacher_name_other']
                        ?? '')));
                    if (stripos($teacher, strtolower($teacherFilter)) === false) {
                        continue;
                    }
                }

                // More filter: voluntary contribution Yes/No from child_data
                if ($volunteerFilter !== '') {
                    $answer = strtolower(trim((string) ($data['volunter_contribute']
                        ?? $data['voluntary_contribute']
                        ?? $data['payment_choice']
                        ?? '')));
                    $normalized = match (true) {
                        in_array($answer, ['yes', 'y', 'pay now', 'now'], true) => 'yes',
                        in_array($answer, ['no', 'n', 'pay later', 'later'], true) => 'no',
                        default => '',
                    };
                    if ($normalized !== $volunteerFilter) {
                        continue;
                    }
                }

                // More filter: parents_group Yes/No from child_data
                if ($parentsGroupFilter !== '' && ! in_array($parentsGroupFilter, ['all', 'select'], true)) {
                    $pgAnswer = '';
                    foreach (['parents_group', 'parent_group', 'planning_group', 'volunter_help', 'volunteer_help'] as $pgKey) {
                        $val = strtolower(trim((string) ($data[$pgKey] ?? '')));
                        if ($val !== '' && $val !== 'null') {
                            $pgAnswer = $val;
                            break;
                        }
                    }
                    $pgNormalized = match (true) {
                        in_array($pgAnswer, ['yes', 'y'], true) => 'yes',
                        in_array($pgAnswer, ['no', 'n'], true) => 'no',
                        default => $pgAnswer,
                    };
                    $pgTarget = match (true) {
                        in_array($parentsGroupFilter, ['yes', 'y'], true) => 'yes',
                        in_array($parentsGroupFilter, ['no', 'n'], true) => 'no',
                        default => $parentsGroupFilter,
                    };
                    if ($pgNormalized !== $pgTarget) {
                        continue;
                    }
                }

                $assigned = $assignedByChild[$child->id] ?? null;

                // When filtering by a specific form, sent/completed rows must
                // have gone through that form config, OR belong to the default
                // Voluntary Contribution workflow if filtering for Voluntary Contribution.
                $isVoluntaryFilter = $formName === '' || in_array(strtolower($formName), ['voluntary contribution', 'voluntary contributions']);
                if ($configIds !== null && ! $assigned && $childTab !== 'not_sent' && ! $isVoluntaryFilter) {
                    continue;
                }

                $childName = (string) ($child->child_name ?? '');
                $parentName = static::parentName($data);
                $parentEmail = (string) ($data['parent_email']
                    ?? $data['email_address']
                    ?? $data['email_id']
                    ?? $data['email']
                    ?? '');
                $school = (string) ($data['school'] ?? $data['school_name'] ?? $data['child_school'] ?? $data['church'] ?? '');

                if ($search !== '') {
                    $haystack = implode(' ', [
                        $childName, $parentName, $parentEmail,
                        $sacrament, $school,
                        (string) ($data['father_firstname'] ?? '').' '.(string) ($data['father_surname'] ?? ''),
                        (string) ($data['mother_firstname'] ?? '').' '.(string) ($data['mother_surname'] ?? ''),
                    ]);
                    if (stripos($haystack, $search) === false) {
                        continue;
                    }
                }

                // Counts run after every filter (including search) so the tab
                // badges always match what each tray actually returns.
                $counts[$childTab]++;

                if ($childTab !== $tab) {
                    continue;
                }

                // Completed date: the payment that completed the workflow,
                // falling back to the form submission date.
                $completedOn = null;
                if ($childTab === 'completed') {
                    $rec = $receiptByChild[$child->id] ?? null;
                    $completedOn = $rec
                        ? optional($rec->paid_at ?? $rec->created_at)->toDateString()
                        : null;
                }
                if ($completedOn === null && $childTab === 'completed') {
                    $completedOn = $assigned?->completed_at?->toDateString();
                }

                $emailedOn = $assigned?->sent_at?->toDateString() ?? optional($child->sent_at)->toDateString();

                $voluntaryReceipt = $voluntaryReceiptByChild[$child->id] ?? $receiptByChild[$child->id] ?? null;
                $receiptAmount = $voluntaryReceipt ? (float) $voluntaryReceipt->amount : null;
                $receiptMethod = $voluntaryReceipt
                    ? trim((string) ($voluntaryReceipt->payment_gateway ?? $voluntaryReceipt->payment_method ?? ''))
                    : '';

                $rows[] = [
                    'child_id' => $child->id,
                    'child_name' => $childName,
                    'parent_name' => $parentName,
                    'parent_email' => $parentEmail,
                    'school' => $school,
                    'sacrament_type' => $sacrament,
                    'form_name' => $formType === 'dynamic_forms' && $formName !== ''
                        ? $formName
                        : ($assigned?->config?->form_name ?? ($formName ?: 'Voluntary Contribution')),
                    'status' => $childTab,
                    'assigned_form_status' => $assigned ? (int) $assigned->status : null,
                    'emailed_on' => $emailedOn,
                    'completed_on' => $completedOn,
                    'created_at' => optional($child->created_at)->toDateString(),
                    'receipt_amount' => $receiptAmount,
                    'contribution_det' => $receiptAmount !== null
                        ? number_format($receiptAmount, 2).' | '.($receiptMethod !== '' ? ucfirst($receiptMethod) : 'Manual')
                        : null,
                ];
            }

            $sortKey = match ($tab) {
                'completed' => 'completed_on',
                'sent' => 'emailed_on',
                default => 'created_at',
            };
            usort($rows, function (array $a, array $b) use ($sortKey) {
                $av = (string) ($a[$sortKey] ?? $a['created_at'] ?? '');
                $bv = (string) ($b[$sortKey] ?? $b['created_at'] ?? '');

                return strcmp($bv, $av);
            });

            $total = count($rows);
            $lastPage = max(1, (int) ceil($total / $limit));
            $offset = ($page - 1) * $limit;

            $response = [
                'data' => array_slice($rows, $offset, $limit),
                'total' => $total,
                'per_page' => $limit,
                'current_page' => $page,
                'last_page' => $lastPage,
                'counts' => $counts,
            ];

            return $response;
        } catch (\Exception $e) {
            Log::error($e);

            throw $e;
        }
    }

    public static function send($request)
    {
        $childIds = array_values(array_unique(array_map('intval', (array) $request->input('child_ids', []))));

        if (empty($childIds)) {
            throw ValidationException::withMessages([
                'child_ids' => 'Select at least one child to send the enrolment form to.',
            ]);
        }

        $children = Child::whereIn('id', $childIds)->whereNull('deleted_at')->get()->keyBy('id');
        $missing = array_diff($childIds, $children->keys()->all());
        if (! empty($missing)) {
            throw ValidationException::withMessages([
                'child_ids' => 'One or more selected records no longer exist: #'.implode(', #', $missing),
            ]);
        }

        $resend = $request->boolean('resend');

        $sent = 0;
        $failed = [];
        $skipped = [];

        foreach ($childIds as $childId) {
            $child = $children->get($childId);
            $data = is_array($child->child_data) ? $child->child_data : [];

            $email = trim((string) ($data['parent_email']
                ?? $data['email_address']
                ?? $data['email_id']
                ?? $data['email']
                ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = [
                    'child_id' => $childId,
                    'message' => 'No valid parent email address on record.',
                ];

                continue;
            }

            // Configs key on the parish; registrations also carry the school
            // in "church", so prefer parish and fall back to church.
            $churchName = trim((string) ($data['parish'] ?? ''))
                ?: trim((string) ($data['church'] ?? ''));
            $sacramentType = (string) ($data['sacrament_type'] ?? $child->sacrament_type ?? '');

            if ($churchName === '' || $sacramentType === '') {
                $failed[] = [
                    'child_id' => $childId,
                    'message' => 'Child record is missing church or sacrament information.',
                ];

                continue;
            }

            // Claim the NOT_SENT → SENT transition atomically before doing any
            // work: two admins racing on the same row resolve to one sender.
            $current = EnrolmentFormStatus::tryFromValue($child->enrolment_form_status);
            if ($current === null) {
                $data = is_array($child->child_data) ? $child->child_data : [];
                $choice = strtolower(trim((string) ($data['payment_choice'] ?? $data['volunter_contribute'] ?? $data['voluntary_contribute'] ?? '')));
                if (in_array($choice, ['later', 'pay later', 'no'], true) || $child->contribution_status === 'scheduled') {
                    $current = EnrolmentFormStatus::NotSent;
                }
            }

            if ($current === null) {
                $skipped[] = [
                    'child_id' => $childId,
                    'message' => 'Not part of the enrolment form workflow.',
                ];

                continue;
            }
            if ($current === EnrolmentFormStatus::Completed) {
                $skipped[] = [
                    'child_id' => $childId,
                    'message' => 'Enrolment already completed after payment.',
                ];

                continue;
            }

            $claimed = false;
            try {
                if ($current === EnrolmentFormStatus::NotSent) {
                    if (! $child->transitionEnrolmentStatus(EnrolmentFormStatus::Sent)) {
                        $skipped[] = [
                            'child_id' => $childId,
                            'message' => 'Already sent by another user.',
                        ];

                        continue;
                    }
                    $claimed = true;
                } elseif (! $resend) {
                    $skipped[] = [
                        'child_id' => $childId,
                        'message' => 'Form link already sent. Use Resend to send it again.',
                    ];

                    continue;
                }

                $assigned = AssignedForm::where('child_id', $childId)
                    ->orderByDesc('id')
                    ->first();

                if ($assigned) {
                    $assigned->update([
                        // Expired links are reactivated; submitted stays submitted.
                        'status' => (int) $assigned->status === 3 ? 1 : (int) $assigned->status,
                        'sent_at' => now(),
                    ]);
                } else {
                    $assigned = AssignedForm::sendExternal($child, $churchName, $sacramentType, '');
                }

                $childName = (string) ($child->child_name ?? '');
                $expiryDays = (int) config('email_templates.external_form.expiry_days', 60);

                $parentName = static::parentName($data);
                if ($parentName === '') {
                    $parentName = (string) ($child->parent_name ?? 'Parent');
                }

                $paymentLinkService = app(PaymentLinkService::class);
                $paymentToken = $paymentLinkService->generateToken($childId, (int) ($child->churches_id ?? 1));
                $frontendUrl = config('email_templates.external_form.frontend_url') ?: config('app.frontend_url', 'http://localhost:3000');
                $paymentUrl = "{$frontendUrl}/contribution/verify?token={$paymentToken}&child_id={$childId}&uuid={$child->uuid}";
                $link = $assigned ? static::buildExternalLink($childId, $assigned->external_form_id) : $paymentUrl;

                $practice = EmailService::practiceFor($child->churches_id);
                $copyrightName = $practice->copyright_name ?? 'Parish Office';

                $userId = auth()->id() ?? request()->user()?->id ?? request()->attributes->get('user_id');

                $templateData = [
                    'child_id' => $childId,
                    'user_id' => $userId,
                    'PARENT_NAME' => $parentName,
                    'INVOICE_PAYMENT_LINK' => $paymentUrl,
                    'CONTRIBUTION_URL' => $paymentUrl,
                    'CONTRIBUTION_LINK' => $paymentUrl,
                    'PAYMENT_LINK' => $paymentUrl,
                    'LINK' => $paymentUrl,
                    'EXTERNAL_FORM_LINK' => $link,
                    'FORM_LINK' => $link,
                    'ENROLMENT_LINK' => $link,
                    'CHILD_NAME' => $childName,
                    'CHILD_FIRST_NAME' => (string) ($data['candidate_first_name'] ?? $childName),
                    'SACRAMENT_TYPE' => $sacramentType,
                    'CHURCH' => $churchName,
                    'REGISTRATION_FEES' => (string) ($data['registration_fees'] ?? ''),
                    'EXPIRY_DATE' => now()->addDays($expiryDays)->format('d/m/Y'),
                    'COPY_YEAR' => now()->year,
                    'COPYRIGHT_NAME' => $copyrightName,
                    'COPYRIGT_NAME' => $copyrightName,
                ];

                $emailSent = EmailService::sendTemplateEmail(
                    $email,
                    EmailTemplateRef::PaymentReceipt->value,
                    $templateData
                );
                if (! $emailSent) {
                    throw new \RuntimeException('Failed to dispatch ETMPL 003 email.');
                }
                $child->sent_at = now();
                $child->save();
                $sent++;
            } catch (\Throwable $e) {
                Log::error('Enrolment form email failed', [
                    'child_id' => $childId,
                    'error' => $e->getMessage(),
                ]);
                if ($claimed) {
                    static::revertClaim($childId);
                }
                $failed[] = [
                    'child_id' => $childId,
                    'message' => 'Failed to send email. Please try again.',
                ];
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
        ];
    }

    /**
     * Child assigned-forms list (child detail → Child Forms tab).
     */
    public static function childForms($request): array
    {
        $childId = (int) $request->input('child_id', 0);
        $child = Child::whereKey($childId)->whereNull('deleted_at')->first();

        if (! $child) {
            throw ValidationException::withMessages([
                'child_id' => 'Child record not found.',
            ]);
        }

        $assignedForms = AssignedForm::where('child_id', $childId)
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $sNo = 1;
        foreach ($assignedForms as $assigned) {
            $rows[] = [
                's_no' => $sNo++,
                'assigned_form_id' => $assigned->id,
                'sent_date' => $assigned->sent_at?->format('d-m-Y'),
                'form_name' => $assigned->config?->form_name ?? (string) $assigned->sacrament_type,
                'status' => match ((int) $assigned->status) {
                    2 => 'Completed',
                    3 => 'Expired',
                    default => 'Sent',
                },
                'completed_date' => $assigned->completed_at?->format('d-m-Y'),
                'view_link' => static::buildExternalLink($childId, $assigned->external_form_id),
            ];
        }

        return ['data' => $rows];
    }

    /**
     * The frontend sends search as a plain string or as {field, text}.
     */
    protected static function searchText(mixed $search): string
    {
        return is_array($search) ? (string) ($search['text'] ?? '') : (string) $search;
    }

    /**
     * Undo a claim when the send could not complete, so the row returns to
     * Not Sent instead of silently showing Sent with no email delivered.
     */
    protected static function revertClaim(int $childId): void
    {
        Child::withoutGlobalScope('church')
            ->whereKey($childId)
            ->where('enrolment_form_status', EnrolmentFormStatus::Sent->value)
            ->update(['enrolment_form_status' => EnrolmentFormStatus::NotSent->value]);
    }

    protected static function parentName(array $data): string
    {
        $father = trim(($data['father_firstname'] ?? $data['father_first_name'] ?? '').' '.($data['father_surname'] ?? ''));
        $mother = trim(($data['mother_firstname'] ?? $data['mother_first_name'] ?? '').' '.($data['mother_surname'] ?? ''));
        $parent = trim($data['parent_name'] ?? $data['parent_full_name'] ?? '');

        return $parent !== '' ? $parent : trim("{$father} | {$mother}", ' |');
    }

    protected static function buildExternalLink(int $childId, ?int $externalFormId): string
    {
        $baseUrl = config('email_templates.external_form.frontend_url') ?: config('app.frontend_url', 'http://localhost:3000');
        $expiryDays = (int) config('email_templates.external_form.expiry_days', 60);

        $encryptedKey = Common::encrypt(json_encode([
            'child_id' => $childId,
            'external_form_id' => $externalFormId,
            'expires_at' => now()->addDays($expiryDays)->timestamp,
        ]));

        return $baseUrl.'/external/form/'.$encryptedKey;
    }

}
