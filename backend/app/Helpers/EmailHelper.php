<?php

namespace App\Helpers;

use App\Enums\EmailTemplateRef;
use App\Helpers\Common;
use App\Jobs\Email\SendMailJob;
use App\Jobs\Pdf\GeneratePdfJob;
use App\Models\Child\Child;
use App\Models\Child\EmailLog;
use App\Services\Email\EmailLogRouter;
use App\Models\Child\Receipt;
use App\Models\ExternalForm\AssignedForm;
use App\Models\ExternalForm\ExternalForm;
use App\Models\ExternalForm\ExternalFormConfig;
use App\Models\Settings\EmailTemplate;
use App\Models\Settings\PracticeConfiguration;
use App\Models\Settings\SchoolList;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;

class EmailHelper
{
    /**
     * Practice configuration for a church, so each parish's parents get that
     * parish's logo/branding. Falls back to the first row (single-parish).
     */
    public static function practiceFor(?int $churchId): ?PracticeConfiguration
    {
        try {
            if ($churchId) {
                $practice = PracticeConfiguration::where('churches_id', $churchId)->first();
                if ($practice) {
                    return $practice;
                }
            }

            return PracticeConfiguration::query()->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Find a template by ref_no with fallback chain.
     */
    public static function findTemplate(?string $refNo): ?EmailTemplate
    {
        if (! empty($refNo)) {
            // 1. Exact match by ref_no
            $template = EmailTemplate::where('ref_no', $refNo)
                ->where('status', 'active')
                ->first();
            if ($template) {
                return $template;
            }

            // 2. Case-insensitive / trimmed match
            $cleanRef = strtolower(trim($refNo));
            $template = EmailTemplate::whereRaw('LOWER(TRIM(ref_no)) = ?', [$cleanRef])
                ->where('status', 'active')
                ->first();
            if ($template) {
                return $template;
            }

            // 3. Match by name
            $template = EmailTemplate::where('name', 'LIKE', '%'.$refNo.'%')
                ->where('status', 'active')
                ->first();
            if ($template) {
                return $template;
            }
        }

        // 4. Match "Confirmation of data received in Registration Process" template
        $template = EmailTemplate::where('name', 'LIKE', '%Confirmation of data received%')
            ->where('status', 'active')
            ->first();
        if ($template) {
            return $template;
        }

        $template = EmailTemplate::where('ref_no', EmailTemplateRef::DataConfirmationFHC->value)
            ->where('status', 'active')
            ->first();
        if ($template) {
            return $template;
        }

        $template = EmailTemplate::where('ref_no', EmailTemplateRef::DataConfirmationConf->value)
            ->where('status', 'active')
            ->first();
        if ($template) {
            return $template;
        }

        $template = EmailTemplate::where('ref_no', EmailTemplateRef::DataConfEnniskerry->value)
            ->where('status', 'active')
            ->first();
        if ($template) {
            return $template;
        }

        $template = EmailTemplate::where('ref_no', EmailTemplateRef::BaptCertRecieved->value)
            ->where('status', 'active')
            ->first();
        if ($template) {
            return $template;
        }

        // 5. Default to first active template (ordered by ascending id)
        return EmailTemplate::where('status', 'active')->orderBy('id', 'asc')->first();
    }

    public static function sendTemplate(?string $refNo, array $data): bool
    {
        $template = self::findTemplate($refNo);

        if (! $template) {
            Log::warning('Email template not found or inactive', ['ref_no' => $refNo]);

            return false;
        }

        $child = $data['child'] ?? null;
        if (! $child instanceof Child && ! empty($data['child_id'])) {
            $child = Child::find($data['child_id']);
        }

        if (! $child instanceof Child) {
            Log::error('Child instance required for email template', ['ref_no' => $refNo]);

            return false;
        }

        if (empty(trim($template->template_content))) {
            Log::error('Template content empty', ['ref_no' => $refNo, 'template_id' => $template->id]);

            return false;
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $recipientEmail = $data['to']
            ?? $childData['email_address']
            ?? $childData['email']
            ?? $childData['parent_email']
            ?? $childData['email_id']
            ?? null;

        if (! $recipientEmail) {
            Log::error('No recipient email found for template', [
                'ref_no' => $refNo,
                'child_id' => $child->id,
                'child_data_keys' => array_keys($childData),
                'has_email_address' => isset($childData['email_address']),
                'has_email' => isset($childData['email']),
                'has_parent_email' => isset($childData['parent_email']),
                'has_email_id' => isset($childData['email_id']),
            ]);

            return false;
        }

        $variables = self::getTemplateVariables($child, $data);
        $renderedContent = self::renderTemplate($template->template_content, $variables, $child->churches_id);
        $renderedSubject = self::renderTemplate($template->name, $variables, $child->churches_id);

        $attachments = self::getAttachments($child, $refNo, $data);

        $emailLog = EmailLog::create([
            'child_id' => $child->id,
            'to_email' => $recipientEmail,
            'subject' => $renderedSubject,
            'ref_no' => $refNo,
            'mail_type' => $data['mail_type'] ?? $refNo ?? 'template',
            'html_content' => $renderedContent,
            'status' => 'pending',
            'created_user_id' => $data['user_id'] ?? null,
        ]);

        $options = [
            'email' => $recipientEmail,
            'subject' => $renderedSubject,
            'content' => $renderedContent,
            'attachments' => $attachments,
            'child_id' => $child->id,
            'ref_no' => $refNo,
            'user_id' => $data['user_id'] ?? null,
            'email_log_uuid' => $emailLog->uuid,
            'email_log_channel' => EmailLogRouter::CHANNEL_CHILD,
        ];

        if (isset($data['from_email']) && isset($data['from_name'])) {
            $options['from_email'] = $data['from_email'];
            $options['from_name'] = $data['from_name'];
        }

        SendMailJob::dispatch($options);

        Log::info('Email template dispatched', [
            'ref_no' => $refNo,
            'to' => $recipientEmail,
            'child_id' => $child->id,
        ]);

        return true;
    }

    public static function sendCustom(array $options): void
    {
        $attachments = $options['attachments'] ?? [];

        $channel = EmailLogRouter::channelForOptions($options);
        $emailLogUuid = $options['email_log_uuid'] ?? null;
        if (! $emailLogUuid) {
            $emailLog = EmailLogRouter::createLog([
                'child_id' => $options['child_id'] ?? null,
                'teacher_id' => $options['teacher_id'] ?? null,
                'to_email' => $options['email'],
                'subject' => $options['subject'] ?? '',
                'ref_no' => $options['ref_no'] ?? 'custom',
                'mail_type' => $options['ref_no'] ?? 'custom',
                'html_content' => $options['content'] ?? '',
                'status' => 'pending',
                'created_user_id' => $options['user_id'] ?? null,
            ], array_merge($options, ['email_log_channel' => $channel]));
            $emailLogUuid = $emailLog->uuid;
        }

        $mailOptions = [
            'email' => $options['email'],
            'subject' => $options['subject'],
            'content' => $options['content'],
            'attachments' => $attachments,
            'child_id' => $options['child_id'] ?? null,
            'teacher_id' => $options['teacher_id'] ?? null,
            'ref_no' => $options['ref_no'] ?? 'custom',
            'user_id' => $options['user_id'] ?? null,
            'email_log_uuid' => $emailLogUuid,
            'email_log_channel' => $channel,
        ];

        if (isset($options['from_email']) && isset($options['from_name'])) {
            $mailOptions['from_email'] = $options['from_email'];
            $mailOptions['from_name'] = $options['from_name'];
        }

        SendMailJob::dispatch($mailOptions);
    }

    /**
     * Send a template-based email using ref_no lookup.
     * No Child model required — just email, ref_no, and a dynamic data array.
     * Placeholder names in templates are fully dynamic: whatever keys exist
     * in $data become available as {KEY}, {{KEY}}, [KEY], or [[KEY]] in
     * the template content.
     */
    public static function sendTemplateEmail(string $email, string $refNo, array $data = []): bool
    {
        $template = self::findTemplate($refNo);

        if (! $template) {
            Log::warning('Email template not found', ['ref_no' => $refNo]);

            return false;
        }

        $child = ! empty($data['child_id']) ? Child::find($data['child_id']) : null;
        $practice = self::practiceFor($child?->churches_id);
        $baseVariables = $child ? self::getTemplateVariables($child, ['extra' => $data]) : [
            'COPYRIGHT_NAME' => $practice->copyright_name ?? 'Parish Office',
            'COPY_YEAR' => now()->year,
        ];
        $variables = array_merge($baseVariables, $data);

        $renderedContent = self::renderTemplate($template->template_content, $variables, $child?->churches_id);
        $renderedSubject = self::renderTemplate($template->name, $variables, $child?->churches_id);

        $attachments = [];
        if ($child) {
            $attachments = self::getAttachments($child, $refNo);
        }

        $channel = EmailLogRouter::channelForOptions(array_merge($data, ['ref_no' => $refNo]));
        $emailLog = EmailLogRouter::createLog([
            'child_id' => $data['child_id'] ?? null,
            'teacher_id' => $data['teacher_id'] ?? null,
            'to_email' => $email,
            'subject' => $renderedSubject,
            'ref_no' => $refNo,
            'mail_type' => $refNo,
            'html_content' => $renderedContent,
            'status' => 'pending',
            'created_user_id' => $data['user_id'] ?? null,
        ], array_merge($data, ['ref_no' => $refNo, 'email_log_channel' => $channel]));

        SendMailJob::dispatch([
            'email' => $email,
            'subject' => $renderedSubject,
            'content' => $renderedContent,
            'attachments' => $attachments,
            'child_id' => $data['child_id'] ?? null,
            'teacher_id' => $data['teacher_id'] ?? null,
            'ref_no' => $refNo,
            'email_log_uuid' => $emailLog->uuid,
            'email_log_channel' => $channel,
        ]);

        Log::info('Template email dispatched', [
            'ref_no' => $refNo,
            'to' => $email,
        ]);

        return true;
    }

    /**
     * Send an external form (enrolment) link email to a parent.
     * Uses ETMPL 180 (Assigned Form 41) template with a plain-HTML fallback
     * when the template is missing or inactive.
     */
    public static function sendExternalFormLink(
        string $email,
        string $childName,
        string $link,
        string $expiryDate,
        ?int $childId = null
    ): bool {
        $refNo = EmailTemplateRef::AssignedForm41->value;
        $churchId = $childId ? Child::find($childId)?->churches_id : null;
        $practice = self::practiceFor($churchId);

        $variables = [
            'CHILD_NAME' => $childName,
            'STUDENT_NAME' => $childName,
            'NAME' => $childName,
            'EXTERNAL_FORM_LINK' => $link,
            'FORM_LINK' => $link,
            'ENROLMENT_LINK' => $link,
            'LINK' => $link,
            'LINK_BUTTON' => '<a href="'.$link.'" style="display:inline-block;padding:10px 20px;color:#fff;background-color:#007bff;text-decoration:none;border-radius:5px;font-weight:bold;">Open Enrolment Form</a>',
            'EXPIRY_DATE' => $expiryDate,
            'EXPIRES_ON' => $expiryDate,
            'COPYRIGHT_NAME' => $practice->copyright_name ?? 'Parish Office',
            'COPY_YEAR' => now()->year,
        ];

        // Direct lookup only — never fall through to unrelated templates.
        $template = EmailTemplate::where('ref_no', $refNo)
            ->where('status', 'active')
            ->first();

        if ($template && ! empty(trim($template->template_content))) {
            $subject = self::renderTemplate($template->name, $variables, $churchId);
            $content = self::renderTemplate($template->template_content, $variables, $churchId);
        } else {
            $subject = 'Enrolment Form Link for '.$childName;
            $fallback = '<p>Dear Parent/Guardian,</p>'
                .'<p>Please complete the enrolment form for <strong>'.e($childName).'</strong>.</p>'
                .'<p><a href="'.e($link).'" style="display:inline-block;padding:10px 20px;color:#fff;background-color:#007bff;text-decoration:none;border-radius:5px;font-weight:bold;">Open Enrolment Form</a></p>'
                .'<p>This link expires on '.e($expiryDate).'.</p>'
                .'<p>If the button does not work, copy this link into your browser:<br>'.e($link).'</p>';
            $content = self::wrapInEmailTemplate($fallback, $churchId);
        }

        $channel = EmailLogRouter::channelForOptions(['child_id' => $childId, 'ref_no' => $refNo]);
        $emailLog = EmailLogRouter::createLog([
            'child_id' => $childId,
            'to_email' => $email,
            'subject' => $subject,
            'ref_no' => $refNo,
            'mail_type' => $refNo,
            'html_content' => $content,
            'status' => 'pending',
        ], ['child_id' => $childId, 'ref_no' => $refNo, 'email_log_channel' => $channel]);

        SendMailJob::dispatch([
            'email' => $email,
            'subject' => $subject,
            'content' => $content,
            'attachments' => [],
            'child_id' => $childId,
            'ref_no' => $refNo,
            'email_log_uuid' => $emailLog->uuid,
            'email_log_channel' => $channel,
        ]);

        Log::info('External form link email dispatched', [
            'to' => $email,
            'child_id' => $childId,
            'ref_no' => $refNo,
        ]);

        return true;
    }

    /**
     * Send "Baptism Certificate Received" email (ETMPL 185) after cert re-entry submission.
     */
    public static function sendBaptismCertReceivedEmail(Child $child, array $extra = []): bool
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];
        $recipientEmail = $extra['to']
            ?? $childData['email_address']
            ?? $childData['email']
            ?? $childData['parent_email']
            ?? $childData['email_id']
            ?? null;

        if (! $recipientEmail) {
            Log::warning('No recipient email found for sendBaptismCertReceivedEmail', [
                'child_id' => $child->id,
            ]);

            return false;
        }

        $candidateName = $child->child_name ?? trim(($childData['candidate_first_name'] ?? '').' '.($childData['candidate_last_name'] ?? $childData['candidate_surname'] ?? ''));
        $data = array_merge([
            'SACRAMENT_TYPE' => $childData['sacrament_type'] ?? $child->sacrament_type ?? '',
            'FIRST_NAME' => $childData['candidate_first_name'] ?? '',
            'LAST_NAME' => $childData['candidate_last_name'] ?? $childData['candidate_surname'] ?? '',
            'CHILD_NAME' => $candidateName,
            'STUDENT_NAME' => $candidateName,
            'NAME' => $candidateName,
            'EMAIL' => $recipientEmail,
            'FATHER_NAME' => trim(($childData['father_first_name'] ?? '').' '.($childData['father_last_name'] ?? '')),
            'MOTHER_NAME' => trim(($childData['mother_first_name'] ?? '').' '.($childData['mother_last_name'] ?? '')),
            'SUBMITTED_DATE' => now()->format('d M Y'),
            'RECEIVED_DATE' => now()->format('d M Y'),
        ], $extra);

        return self::sendTemplate(EmailTemplateRef::BaptCertRecieved->value, [
            'to' => $recipientEmail,
            'child' => $child,
            'mail_type' => 'baptism_cert_received',
            'extra' => $data,
        ]);
    }

    public static function getTemplateVariables(Child $child, array $data = []): array
    {
        $childData = $child->child_data ?? [];

        $candidateName = trim(($childData['candidate_first_name'] ?? '').' '.($childData['candidate_last_name'] ?? ''));
        $nameParts = array_filter(array_map('trim', explode(' ', $candidateName)));
        $firstName = $nameParts[0] ?? '';
        $surname = count($nameParts) > 1 ? (string) end($nameParts) : '';

        $fatherName = trim(($childData['father_first_name'] ?? $childData['father_firstname'] ?? '').' '.($childData['father_last_name'] ?? $childData['father_surname'] ?? ''));
        if (! $fatherName && ! empty($childData['father_name'])) {
            $fatherName = $childData['father_name'];
        }
        $fatherNameParts = array_filter(array_map('trim', explode(' ', $fatherName)));
        $fatherFirstName = $childData['father_first_name'] ?? $childData['father_firstname'] ?? ($fatherNameParts[0] ?? '');
        $fatherSurname = $childData['father_last_name'] ?? $childData['father_surname'] ?? (count($fatherNameParts) > 1 ? (string) end($fatherNameParts) : '');

        $motherName = trim(($childData['mother_first_name'] ?? $childData['mother_firstname'] ?? '').' '.($childData['mother_last_name'] ?? $childData['mother_surname'] ?? ''));
        if (! $motherName && ! empty($childData['mother_name'])) {
            $motherName = $childData['mother_name'];
        }
        $motherNameParts = array_filter(array_map('trim', explode(' ', $motherName)));
        $motherFirstName = $childData['mother_first_name'] ?? $childData['mother_firstname'] ?? ($motherNameParts[0] ?? '');
        $motherSurname = $childData['mother_last_name'] ?? $childData['mother_surname'] ?? (count($motherNameParts) > 1 ? (string) end($motherNameParts) : '');

        $practice = self::practiceFor($child->churches_id);

        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
        $contribUrl = "{$frontendUrl}/contribution/verify?child_id={$child->id}&uuid={$child->uuid}";
        $parentFullName = $fatherName ?: $motherName ?: 'Parent';
        $parentFirstName = $fatherFirstName ?: $motherFirstName ?: 'Parent';

        $receipt = $data['receipt'] ?? null;
        if (! $receipt && $child) {
            $receipt = Receipt::where('child_id', $child->id)
                ->where('status', 'completed')
                ->latest('id')
                ->first();
        }

        $receiptAmount = '';
        if ($receipt) {
            $receiptAmount = '€'.number_format((float) ($receipt->base_amount ?: $receipt->amount), 2);
        } elseif (! empty($data['extra']['RECEIPT_AMOUNT'])) {
            $receiptAmount = $data['extra']['RECEIPT_AMOUNT'];
        } elseif (! empty($data['extra']['AMOUNT'])) {
            $rawAmount = $data['extra']['AMOUNT'];
            $receiptAmount = str_starts_with((string) $rawAmount, '€') ? $rawAmount : '€'.number_format((float) $rawAmount, 2);
        }

        $variables = [
            'STUDENT_NAME' => $candidateName,
            'CHILD_NAME' => $candidateName,
            'NAME' => $candidateName,
            'STUDENT' => $candidateName,
            'CHILD' => $candidateName,
            'PARENT_NAME' => $parentFullName,
            'PARENT_FULLNAME' => $parentFullName,
            'PARENT_FULL_NAME' => $parentFullName,
            'PARENT_FIRSTNAME' => $parentFirstName,
            'PARENT_FIRST_NAME' => $parentFirstName,
            'PARENT_SURNAME' => ($childData['father_last_name'] ?? $childData['father_surname'] ?? $childData['mother_last_name'] ?? $childData['mother_surname'] ?? ''),
            'PARENT_LAST_NAME' => ($childData['father_last_name'] ?? $childData['father_surname'] ?? $childData['mother_last_name'] ?? $childData['mother_surname'] ?? ''),
            'PARENT_LASTNAME' => ($childData['father_last_name'] ?? $childData['father_surname'] ?? $childData['mother_last_name'] ?? $childData['mother_surname'] ?? ''),
            'STUDENT_FIRST_NAME' => $firstName,
            'STUDENT_FIRSTNAME' => $firstName,
            'CHILD_FIRST_NAME' => $firstName,
            'CHILD_FIRSTNAME' => $firstName,
            'FIRST_NAME' => $firstName,
            'STUDENT_SURNAME' => $surname,
            'STUDENT_LAST_NAME' => $surname,
            'STUDENT_LASTNAME' => $surname,
            'CHILD_SURNAME' => $surname,
            'CHILD_LAST_NAME' => $surname,
            'CHILD_LASTNAME' => $surname,
            'LAST_NAME' => $surname,
            'PRIMARY_CONTACT_NAME' => $parentFirstName ?: $parentFullName ?: 'Parent/Guardian',
            'SACRAMENT_TYPE' => $childData['sacrament_type'] ?? null,
            'EXTERNAL_EMAIL_LINK' => $data['extra']['EXTERNAL_EMAIL_LINK'] ?? self::generateExternalFormLink($child),
            'REGISTER_LINK' => $data['extra']['REGISTER_LINK'] ?? self::generateExternalFormLink($child),
            'REGISTER_NOW_LINK' => $data['extra']['REGISTER_NOW_LINK'] ?? self::generateExternalFormLink($child),
            'REGISTER_NOW_BUTTON' => '<a href="'.($data['extra']['EXTERNAL_EMAIL_LINK'] ?? self::generateExternalFormLink($child)).'" style="background:#91b9b2;border:4px double #ffffff;color:#333333;display:inline-block;font-family:sans-serif;font-size:15px;line-height:15px;padding:13px 25px;text-decoration:none;">Register Now</a>',
            'REGISTRATION_URL' => $data['extra']['REGISTRATION_URL'] ?? self::generateRegistrationLink($child),
            'EXTERNAL_FORM_LINK' => $data['extra']['EXTERNAL_FORM_LINK'] ?? self::generateExternalFormLink($child),
            'FORM_LINK' => $data['extra']['FORM_LINK'] ?? self::generateExternalFormLink($child),
            'INVOICE_PAYMENT_LINK' => $contribUrl,
            'CONTRIBUTION_URL' => $contribUrl,
            'CONTRIBUTION_LINK' => $contribUrl,
            'PAYMENT_LINK' => $contribUrl,
            'PAYMENT_URL' => $contribUrl,
            'CONTRIBUTION_BUTTON' => '<a href="'.$contribUrl.'" style="background:#91b9b2;border:4px double #ffffff;color:#333333;display:inline-block;font-family:sans-serif;font-size:15px;line-height:15px;padding:13px 25px;text-decoration:none;">Make a Voluntary Contribution</a>',
            'PAYMENT_BUTTON' => '<a href="'.$contribUrl.'" style="background:#91b9b2;border:4px double #ffffff;color:#333333;display:inline-block;font-family:sans-serif;font-size:15px;line-height:15px;padding:13px 25px;text-decoration:none;">Make a Voluntary Contribution</a>',
            'REGISTRATION_CHILD_DETAILS' => '<p style="margin:0 0 10px;font-size:13px;"><strong>Child Name:</strong> '.htmlspecialchars($candidateName).'<br><strong>Sacrament:</strong> '.htmlspecialchars($childData['sacrament_type'] ?? '').'<br><strong>School:</strong> '.htmlspecialchars($childData['school_name'] ?? $childData['child_school'] ?? $childData['school'] ?? '').'</p>',
            'RECEIPT_AMOUNT' => $receiptAmount,
            'AMOUNT' => $receiptAmount ?: ($receipt ? number_format((float) ($receipt->base_amount ?: $receipt->amount), 2) : ''),
            'RECEIPT_NUMBER' => $receipt?->uuid ?? '',
            'RECEIPT_DATE' => $receipt?->paid_at?->format('d M Y') ?? now()->format('d M Y'),
            'COPYRIGHT_NAME' => $practice->copyright_name ?? 'Parish Office',
            'COPYRIGT_NAME' => $practice->copyright_name ?? 'Parish Office',
            'COPY_YEAR' => now()->year,
            'CURRENT_YEAR' => now()->year,
            'YEAR' => now()->year,
            'REGISTRATION_DATE' => $child->created_at?->format('d M Y') ?? now()->format('d M Y'),
            'STATUS' => $child->status,
            'EMAIL' => $childData['email_address'] ?? $childData['parent_email'] ?? $childData['email_id'] ?? null,
            'FATHER_NAME' => $fatherName,
            'FATHER_FIRST_NAME' => $fatherFirstName,
            'FATHER_FIRSTNAME' => $fatherFirstName,
            'FATHER_SURNAME' => $fatherSurname,
            'FATHER_LAST_NAME' => $fatherSurname,
            'FATHER_LASTNAME' => $fatherSurname,
            'MOTHER_NAME' => $motherName,
            'MOTHER_FIRST_NAME' => $motherFirstName,
            'MOTHER_FIRSTNAME' => $motherFirstName,
            'MOTHER_SURNAME' => $motherSurname,
            'MOTHER_LAST_NAME' => $motherSurname,
            'MOTHER_LASTNAME' => $motherSurname,
            'REF_NO' => (string) ($childData['ref_no'] ?? $child->ref_no ?? $child->id),
        ];

        // Look up registration fees and meeting location from school list
        $schoolName = $childData['school_name'] ?? $childData['child_school'] ?? $childData['school'] ?? null;
        $registrationFees = null;
        $meetingLocation = '';
        if ($schoolName) {
            $school = SchoolList::resolveSchool($schoolName, $child->churches_id);
            $registrationFees = $school->registration_fees ?? null;
            $meetingLocation = $school->meeting_location ?? '';
        }

        $variables['REGISTRATION_FEES'] = $registrationFees !== null
            ? '€'.number_format((float) $registrationFees, 2)
            : '';

        $variables['CONTRIBUTION_AMOUNT'] = $data['extra']['CONTRIBUTION_AMOUNT']
            ?? $data['CONTRIBUTION_AMOUNT']
            ?? ($registrationFees !== null ? number_format((float) $registrationFees, 2) : '50.00');

        $variables['MEETING_LOCATION'] = $meetingLocation;
        $variables['MEETING_SENTENCE'] = $meetingLocation ? "The preparatory meetings will take place at {$meetingLocation}." : '';

        foreach ($childData as $key => $value) {
            if (! is_array($value) && ! is_object($value)) {
                $variables['CUSTOM_'.strtoupper($key)] = $value;
                $variables[strtoupper((string) $key)] = $value;
            }
        }

        if (! empty($data['extra'])) {
            $variables = array_merge($variables, $data['extra']);
        }

        return $variables;
    }

    public static function renderTemplate(string $content, array $variables, ?int $churchId = null): string
    {
        // Whitelist of tokens that legitimately supply pre-formatted HTML elements
        $htmlTokens = [
            'REGISTER_NOW_BUTTON',
            'CONTRIBUTION_BUTTON',
            'PAYMENT_BUTTON',
            'LINK_BUTTON',
            'EXTERNAL_EMAIL_LINK',
            'REGISTER_LINK',
            'REGISTER_NOW_LINK',
            'REGISTRATION_URL',
            'EXTERNAL_FORM_LINK',
            'FORM_LINK',
            'INVOICE_PAYMENT_LINK',
            'CONTRIBUTION_URL',
            'CONTRIBUTION_LINK',
            'PAYMENT_LINK',
            'PAYMENT_URL',
        ];

        foreach ($variables as $key => $value) {
            $isHtmlToken = in_array(strtoupper($key), $htmlTokens, true);
            // Plain text tokens are sanitized against HTML/script injection while preserving valid chars
            $replacement = $isHtmlToken
                ? (string) $value
                : htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            // Support common placeholder syntaxes used in template editors.
            // Support common placeholder syntaxes with optional whitespace, case-insensitive
            $escapedKey = preg_quote($key, '/');
            $content = preg_replace('/\[\[\s*'.$escapedKey.'\s*\]\]/i', $replacement, $content);
            $content = preg_replace('/\{\{\s*'.$escapedKey.'\s*\}\}/i', $replacement, $content);
            $content = preg_replace('/\[\s*'.$escapedKey.'\s*\]/i', $replacement, $content);
            $content = preg_replace('/\{\s*'.$escapedKey.'\s*\}/i', $replacement, $content);
        }

        // Detect subject line: short, no HTML tags, no DOCTYPE
        // Subject lines should never be wrapped in email template
        $isSubject = strlen($content) < 300
            && ! preg_match('/<[a-z]/i', $content)
            && ! preg_match('/<!DOCTYPE/i', $content);

        if ($isSubject) {
            return $content;
        }

        // Wrap in email template only if not already a full HTML document.
        // Full documents contain <!DOCTYPE html, <html tags, or full body/table layouts.
        $alreadyWrapped = preg_match('/<!DOCTYPE\s+html/i', $content)
            || preg_match('/<html[\s>]/i', $content)
            || preg_match('/<body[\s>]/i', $content)
            || (preg_match('/Sacramental Registration/i', $content) && preg_match('/Parish Office/i', $content));

        if (! $alreadyWrapped) {
            $content = self::wrapInEmailTemplate($content, $churchId);
        }

        return $content;
    }

    /**
     * Wrap template content in a proper HTML email structure.
     */
    public static function wrapInEmailTemplate(string $content, ?int $churchId = null): string
    {
        // Step 1: Extract <style> blocks from content
        $extractedStyles = '';
        $content = preg_replace_callback('/<style[^>]*>(.*?)<\/style>/is', function ($matches) use (&$extractedStyles) {
            $extractedStyles .= "\n".$matches[0];

            return '';
        }, $content);

        // Step 2: If no <style> blocks found, detect raw CSS before first real HTML tag
        if (empty(trim($extractedStyles))) {
            // Find the first actual HTML structural tag (with < prefix)
            // This avoids matching CSS selectors like "table, td {"
            $htmlTagPos = self::findFirstHtmlTagPosition($content);

            if ($htmlTagPos > 0) {
                $potentialCss = rtrim(substr($content, 0, $htmlTagPos));

                if (! empty($potentialCss) && self::looksLikeCss($potentialCss)) {
                    $extractedStyles = '<style>'.$potentialCss.'</style>';
                    // Remove CSS from content using substr (reliable, not str_replace)
                    $content = ltrim(substr($content, $htmlTagPos));
                }
            }
        }

        // Step 3: If content has <html> tag, inject styles and return
        if (preg_match('/<html[\s>]/i', $content)) {
            if ($extractedStyles) {
                if (preg_match('/<\/head>/i', $content)) {
                    $content = preg_replace('/<\/head>/i', $extractedStyles."\n</head>", $content, 1);
                } else {
                    $content = preg_replace('/(<head[^>]*>)/i', '$1'.$extractedStyles, $content, 1);
                }
            }

            return $content;
        }

        // Step 4: Wrap content in the email template structure
        $practice = self::practiceFor($churchId);
        $copyrightName = $practice->copyright_name ?? 'Parish Office';
        $logo = $practice->logo ?? '';
        $year = now()->year;

        $logoHtml = '';
        if ($logo) {
            $logoSrc = $logo;
            if (str_starts_with($logo, '/')) {
                $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                $logoSrc = $frontendUrl.$logo;
            }
            $logoHtml = '<img src="'.$logoSrc.'" alt="Logo" style="height: 60px; display: block;">';
        }

        return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Email</title>
    '.$extractedStyles.'
</head>
<body style="margin: 0; padding: 0; background-color: #f4f5f7; font-family: Georgia, \'Times New Roman\', Times, serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f4f5f7;">
        <tr>
            <td align="center" style="padding: 40px 20px;">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; width: 100%;">
                    <!-- Header with Logo and Church Name -->
                    <tr>
                        <td style="background-color: #3b4a5c; padding: 20px 30px; border-radius: 8px 8px 0 0;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="vertical-align: middle;">
                                        '.$logoHtml.'
                                    </td>
                                    <td style="vertical-align: middle; text-align: right; padding-left: 20px;">
                                        <span style="color: #ffffff; font-size: 18px; font-weight: bold; font-family: Georgia, serif;">'.htmlspecialchars($copyrightName).'</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <!-- Sub Header -->
                    <tr>
                        <td style="background-color: #d4e6f1; padding: 15px 30px; text-align: center; border-bottom: 3px solid #3b4a5c;">
                            <span style="font-size: 20px; font-weight: bold; color: #2c3e50; font-family: Georgia, serif;">Sacramental Registration</span>
                        </td>
                    </tr>
                    <!-- Content -->
                    <tr>
                        <td style="background-color: #ffffff; padding: 30px; line-height: 1.8; color: #333333; font-size: 14px;">
                            '.$content.'
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #ecf0f1; padding: 15px 30px; border-radius: 0 0 8px 8px; text-align: right;">
                            <span style="font-size: 12px; color: #7f8c8d; font-style: italic;">Sacramental Registration</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>';
    }

    /**
     * Public-facing registration link generator (no auth required).
     * Used by SendStageEmailNotification listener.
     */
    public static function generateRegistrationLinkPublic(Child $child): string
    {
        return self::generateRegistrationLink($child);
    }

    private static function generateRegistrationLink(Child $child): string
    {
        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $rawSacrament = strtolower(trim((string) ($childData['sacrament_type'] ?? $childData['registration_type'] ?? $child->email_type ?? '')));
        $isConfirmation = str_contains($rawSacrament, 'confirmation');
        $path = $isConfirmation ? '/confirmation' : '/firstcommunion';
        $type = $isConfirmation ? 'confirmation' : 'communion';
        $sacramentType = $isConfirmation ? 'Confirmation' : 'First Holy Communion';

        $queryParams = http_build_query(array_filter([
            'type' => $type,
            'sacrament_type' => $childData['sacrament_type'] ?? $sacramentType,
            'parish' => $childData['parish'] ?? null,
            'church' => $childData['church'] ?? null,
            'child_id' => $child->id,
            'uuid' => $child->uuid,
            'candidate_first_name' => $childData['candidate_first_name'] ?? null,
            'candidate_last_name' => $childData['candidate_last_name'] ?? $childData['candidate_surname'] ?? null,
            'email_address' => $childData['email_address'] ?? $childData['email'] ?? null,
            'mobile_number' => $childData['mobile_number'] ?? $childData['mobile'] ?? null,
            'father_first_name' => $childData['father_first_name'] ?? null,
            'father_last_name' => $childData['father_last_name'] ?? $childData['father_surname'] ?? null,
            'mother_first_name' => $childData['mother_first_name'] ?? null,
            'mother_last_name' => $childData['mother_last_name'] ?? $childData['mother_surname'] ?? null,
            'date_of_birth' => $childData['date_of_birth'] ?? null,
            'street_address' => $childData['street_address'] ?? null,
            'address_line_2' => $childData['address_line_2'] ?? null,
            'city' => $childData['city'] ?? null,
            'county' => $childData['county'] ?? null,
            'eircode' => $childData['eircode'] ?? null,
            'country' => $childData['country'] ?? null,
            'home_schooled' => $childData['home_schooled'] ?? null,
            'school_name' => $childData['school_name'] ?? $childData['child_school'] ?? $childData['school'] ?? null,
            'baptised_catholic' => $childData['baptised_catholic'] ?? null,
            'baptised_parish' => $childData['baptised_parish'] ?? null,
            'baptism_date' => $childData['baptism_date'] ?? null,
        ]));

        return "{$frontendUrl}{$path}?{$queryParams}";
    }

    public static function generateExternalFormLink(Child $child): string
    {
        try {
            $externalForm = ExternalForm::where('child_id', $child->id)
                ->orderByDesc('id')
                ->first();

            if (! $externalForm) {
                $externalForm = ExternalForm::create([
                    'child_id' => $child->id,
                    'form_data' => is_array($child->child_data) ? $child->child_data : [],
                    'status' => 1,
                    'email_verified' => false,
                ]);
            } else {
                $externalForm->update([
                    'status' => 1,
                    'email_verified' => false,
                    'email_verified_at' => null,
                ]);
            }

            $assignedForm = AssignedForm::where('child_id', $child->id)
                ->orderByDesc('id')
                ->first();

            if ($assignedForm) {
                $assignedForm->update([
                    'status' => 1,
                    'completed_at' => null,
                ]);
            } else {
                $childData = is_array($child->child_data) ? $child->child_data : [];
                $churchName = $childData['church'] ?? $childData['parish'] ?? $child->church_name ?? '';
                $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? $child->sacrament_type ?? 'First Holy Communion';
                $config = ExternalFormConfig::getConfig($churchName, $sacramentType);

                AssignedForm::create([
                    'child_id' => $child->id,
                    'church_name' => $churchName,
                    'sacrament_type' => $sacramentType,
                    'external_form_config_id' => $config?->id ?? null,
                    'external_form_id' => $externalForm->id,
                    'status' => 1,
                    'sent_at' => now(),
                ]);
            }

            $baseUrl = config('email_templates.external_form.frontend_url') ?: config('app.frontend_url', 'http://localhost:3000');
            $expiryDays = (int) config('email_templates.external_form.expiry_days', 60);

            $encryptedKey = Common::encrypt(json_encode([
                'child_id' => $child->id,
                'external_form_id' => $externalForm->id,
                'expires_at' => now()->addDays($expiryDays)->timestamp,
            ]));

            return "{$baseUrl}/external/?{$encryptedKey}";
        } catch (\Throwable $e) {
            Log::warning('Could not generate external form link', ['child_id' => $child->id, 'error' => $e->getMessage()]);

            $baseUrl = config('email_templates.external_form.frontend_url') ?: config('app.frontend_url', 'http://localhost:3000');

            return "{$baseUrl}/external/?child_id={$child->id}";
        }
    }

    public static function getAttachments(Child $child, ?string $refNo = null, array $data = []): array
    {
        $attachments = [];

        $schoolId = config('app.default_school_id', 1);
        $certPath = storage_path("app/schools/{$schoolId}/pdfs/{$child->id}/certificate.pdf");

        if (file_exists($certPath)) {
            $attachments[] = $certPath;
        }

        $confirmRefNos = [
            EmailTemplateRef::DataConfirmationFHC->value,
            EmailTemplateRef::DataConfirmationConf->value,
            EmailTemplateRef::DataConfEnniskerry->value,
        ];
        $invoiceRefNo = EmailTemplateRef::ContributionInvoice->value;

        // Handle Contribution Invoice (ETMPL 128) - attach receipt PDF
        if ($refNo === $invoiceRefNo) {
            $receipt = $data['receipt'] ?? null;
            if (! $receipt) {
                $receipt = Receipt::where('child_id', $child->id)
                    ->where('status', 'completed')
                    ->latest('id')
                    ->first();
            }

            if ($receipt) {
                $receiptPdfPath = storage_path("app/receipts/{$child->id}/Receipt_{$receipt->uuid}_".now()->format('Y-m-d').'.pdf');

                if (! file_exists($receiptPdfPath)) {
                    try {
                        GeneratePdfJob::dispatchSync(
                            type: 'receipt',
                            childId: $child->id,
                            receiptUuid: $receipt->uuid,
                        );

                        Log::info('Generated receipt PDF synchronously for email attachment', [
                            'child_id' => $child->id,
                            'receipt_uuid' => $receipt->uuid,
                        ]);
                    } catch (\Exception $e) {
                        Log::warning('Failed to generate receipt PDF for email attachment', [
                            'child_id' => $child->id,
                            'receipt_uuid' => $receipt->uuid,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                if (file_exists($receiptPdfPath)) {
                    $attachments[] = $receiptPdfPath;
                }
            }

            return $attachments;
        }

        // Only generate registration form PDF for data confirmation template
        if (! in_array($refNo, $confirmRefNos)) {
            return $attachments;
        }

        // Check for existing PDF first — reuse if available
        $childData = is_array($child->child_data) ? $child->child_data : [];
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', ($childData['candidate_first_name'] ?? 'Child'));
        $regDir = storage_path("app/registrations/{$child->id}");
        $existingPdfPath = "{$regDir}/Registration_Form_{$safeName}.pdf";

        if (! file_exists($existingPdfPath)) {
            try {
                GeneratePdfJob::dispatchSync(
                    type: 'registration',
                    childId: $child->id,
                );

                Log::info('Generated registration PDF synchronously for email attachment', [
                    'child_id' => $child->id,
                    'ref_no' => $refNo,
                ]);
            } catch (\Exception $e) {
                Log::warning('Failed to generate registration PDF for email attachment', [
                    'child_id' => $child->id,
                    'ref_no' => $refNo,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (file_exists($existingPdfPath)) {
            $attachments[] = $existingPdfPath;
        }

        return $attachments;
    }

    /**
     * Find the position of the first real HTML structural tag in content.
     * Returns byte offset or 0 if none found.
     */
    private static function findFirstHtmlTagPosition(string $content): int
    {
        // Match actual HTML opening tags: <div, <table, <p>, <a , <span, <img, etc.
        // Must have < prefix to avoid matching CSS selectors like "table, td {"
        if (preg_match('/<(?:!DOCTYPE\s+html|html[\s>]|div[\s>\b]|table[\s>\b]|thead[\s>\b]|tbody[\s>\b]|tr[\s>\b]|td[\s>\b]|th[\s>\b]|p[\s>\b]|a[\s>\b]|span[\s>\b]|img[\s>\b]|section[\s>\b]|article[\s>\b]|header[\s>\b]|footer[\s>\b]|h[1-6][\s>\b]|ul[\s>\b]|ol[\s>\b]|li[\s>\b]|br[\s\/>])\b/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $matches[0][1];
        }

        return 0;
    }

    /**
     * Check if a string looks like CSS code.
     */
    private static function looksLikeCss(string $text): bool
    {
        return
            preg_match('/\/\*.*?\*\//s', $text) ||           // CSS comments
            preg_match('/@media\s/', $text) ||               // @media rules
            preg_match('/!important/', $text) ||             // !important declarations
            preg_match('/:\s*\d+px/', $text) ||              // px values
            preg_match('/:\s*#[0-9a-fA-F]{3,6}/', $text) || // hex colors
            preg_match('/margin|padding|border|font-size|background|text-decoration/i', $text);
    }
}
