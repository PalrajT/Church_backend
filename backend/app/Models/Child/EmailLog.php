<?php

namespace App\Models\Child;

use App\Helpers\EmailHelper;
use App\Jobs\Email\SendMailJob;
use App\Models\BaseEmailLog;
use App\Models\Settings\EmailTemplate;
use App\Models\Settings\TeacherList;
use App\Models\System\SystemEmailLog;
use App\Models\Teacher\TeacherEmailLog;
use App\Services\Email\EmailLogRouter;
use Illuminate\Support\Facades\Log;

class EmailLog extends BaseEmailLog
{
    protected $table = 'email_logs';

    protected static string $channel = 'child';

    protected $fillable = [
        'uuid', 'message_id', 'child_id', 'to_email', 'cc_email', 'subject', 'ref_no',
        'mail_type', 'html_content', 'recipients', 'status', 'error_message',
        'sent_user_id', 'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static function childIndex(object $request)
    {
        return static::index($request);
    }

    /**
     * Unified omnibus email sending method.
     * Supports:
     * 1. Pre-defined template emails (template_id or ref_no) with child or teacher context.
     * 2. Run-time defined custom emails (to, subject, content) with optional parish wrapping.
     * 3. Hybrid emails (template with custom subject/content overrides).
     * 4. Bulk recipients (child_ids, teacher_ids, or array of emails).
     * 5. Log actions (send, resend, forward) on existing EmailLog records.
     */
    public static function sendMail(object $request): array
    {
        try {
            // 1. Check if acting on an existing email log record (send, resend, forward)
            $action = $request->action ?? null;
            $hasExistingLog = ! empty($request->email_log_id)
                || ! empty($request->email_log_uuid)
                || (! empty($request->uuid) && in_array($action, ['send', 'resend', 'forward'], true));

            if ($hasExistingLog && in_array($action, ['send', 'resend', 'forward'], true)) {
                if (empty($request->uuid)) {
                    if (! empty($request->email_log_uuid)) {
                        $request->uuid = $request->email_log_uuid;
                    } elseif (! empty($request->email_log_id)) {
                        $existing = static::find($request->email_log_id);
                        $request->uuid = $existing?->uuid;
                    }
                }

                $targetClass = static::class;
                if (! empty($request->uuid)) {
                    $existingLog = EmailLogRouter::findByUuid($request->uuid, $request->email_log_channel ?? null);
                    if ($existingLog) {
                        $targetClass = get_class($existingLog);
                    }
                }

                $logResult = $targetClass::action($request);

                return [
                    'success' => (bool) $logResult,
                    'count' => $logResult ? 1 : 0,
                    'logs' => $logResult ? [$logResult] : [],
                ];
            }

            // 2. Resolve template if template_id or ref_no provided
            $template = null;
            $templateId = $request->template_id ?? null;
            $refNo = $request->ref_no ?? null;

            if ($templateId) {
                $template = EmailTemplate::find($templateId);
                if ($template && empty($refNo)) {
                    $refNo = $template->ref_no;
                }
            } elseif ($refNo) {
                $template = EmailHelper::findTemplate($refNo);
            }

            $templateSubject = $template?->name ?? '';
            $templateContent = $template?->template_content ?? '';

            // Runtime custom overrides or pure custom content
            $customSubject = $request->subject !== null ? trim((string) $request->subject) : null;
            $customContent = $request->content !== null ? (string) $request->content : null;

            $baseSubject = $customSubject !== null && $customSubject !== '' ? $customSubject : $templateSubject;
            $baseContent = $customContent !== null && $customContent !== '' ? $customContent : $templateContent;

            if (empty(trim($baseSubject)) && empty(trim($baseContent))) {
                return [
                    'success' => false,
                    'error' => 'Email subject and content are required, or a valid template must be specified.',
                ];
            }

            // 3. Resolve targets
            $childIds = $request->child_ids ?? ($request->child_id ? [$request->child_id] : []);
            $teacherIds = $request->teacher_ids ?? [];
            $toRaw = $request->to ?? $request->to_email ?? null;

            $toEmails = [];
            if ($toRaw) {
                $toEmails = is_array($toRaw)
                    ? array_filter(array_map('trim', $toRaw))
                    : array_filter(array_map('trim', explode(',', (string) $toRaw)));
            }

            $extraPlaceholders = (array) ($request->placeholders ?? $request->data ?? $request->extra ?? []);
            $runtimeAttachments = (array) ($request->attachments ?? []);
            $cc = $request->cc ?? $request->cc_email ?? null;
            $wrapLayout = $request->wrap_layout ?? true;
            $userId = $request->user?->id ?? null;

            $createdLogs = [];

            // Case A: Children -> email_logs
            if (! empty($childIds)) {
                $children = Child::whereIn('id', (array) $childIds)->get();
                foreach ($children as $child) {
                    $childData = is_array($child->child_data) ? $child->child_data : [];
                    $recipientEmail = (count($childIds) === 1 && ! empty($toEmails))
                        ? reset($toEmails)
                        : ($childData['email_address']
                            ?? $childData['email']
                            ?? $childData['parent_email']
                            ?? $childData['email_id']
                            ?? null);

                    if (! $recipientEmail) {
                        Log::warning('No recipient email found for child in sendMail', ['child_id' => $child->id]);
                        continue;
                    }

                    $variables = EmailHelper::getTemplateVariables($child, ['extra' => $extraPlaceholders]);
                    $variables = array_merge($variables, $extraPlaceholders);

                    $renderedSubject = EmailHelper::renderTemplate($baseSubject, $variables, $child->churches_id);
                    $renderedContent = EmailHelper::renderTemplate($baseContent, $variables, $child->churches_id);

                    if ($wrapLayout && ! preg_match('/<!DOCTYPE\s+html/i', $renderedContent) && ! preg_match('/<html[\s>]/i', $renderedContent)) {
                        $renderedContent = EmailHelper::wrapInEmailTemplate($renderedContent, $child->churches_id);
                    }

                    $childAttachments = EmailHelper::getAttachments($child, $refNo);
                    $finalAttachments = array_merge($childAttachments, $runtimeAttachments);

                    $log = static::create([
                        'child_id' => $child->id,
                        'to_email' => $recipientEmail,
                        'cc_email' => is_array($cc) ? implode(', ', $cc) : $cc,
                        'subject' => $renderedSubject,
                        'ref_no' => $refNo ?? 'custom',
                        'mail_type' => $refNo ?? 'custom',
                        'html_content' => $renderedContent,
                        'status' => 'pending',
                        'created_user_id' => $userId,
                    ]);

                    SendMailJob::dispatch([
                        'email' => $recipientEmail,
                        'cc_email' => $cc,
                        'subject' => $renderedSubject,
                        'content' => $renderedContent,
                        'attachments' => $finalAttachments,
                        'child_id' => $child->id,
                        'ref_no' => $refNo ?? 'custom',
                        'email_log_uuid' => $log->uuid,
                        'email_log_channel' => EmailLogRouter::CHANNEL_CHILD,
                        'user_id' => $userId,
                    ]);

                    $createdLogs[] = $log;
                }
            }

            // Case B: Teachers -> teacher_email_logs
            elseif (! empty($teacherIds)) {
                $teachers = TeacherList::whereIn('id', (array) $teacherIds)
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->get();

                foreach ($teachers as $teacher) {
                    $recipientEmail = trim($teacher->email);
                    if (! $recipientEmail) {
                        continue;
                    }

                    $variables = array_merge([
                        'TEACHER_NAME' => ($teacher->title ? $teacher->title.' ' : '').$teacher->name,
                        'TEACHER_EMAIL' => $teacher->email,
                        'SCHOOL_NAME' => $teacher->school ?? '',
                        'CLASS' => $teacher->class ?? '',
                        'COPY_YEAR' => now()->year,
                    ], $extraPlaceholders);

                    $renderedSubject = EmailHelper::renderTemplate($baseSubject, $variables);
                    $renderedContent = EmailHelper::renderTemplate($baseContent, $variables);

                    if ($wrapLayout && ! preg_match('/<!DOCTYPE\s+html/i', $renderedContent) && ! preg_match('/<html[\s>]/i', $renderedContent)) {
                        $renderedContent = EmailHelper::wrapInEmailTemplate($renderedContent);
                    }

                    $log = TeacherEmailLog::create([
                        'teacher_id' => $teacher->id,
                        'to_email' => $recipientEmail,
                        'cc_email' => is_array($cc) ? implode(', ', $cc) : $cc,
                        'subject' => $renderedSubject,
                        'ref_no' => $refNo ?? 'teacher_bulk_email',
                        'mail_type' => $refNo ?? 'teacher_bulk_email',
                        'html_content' => $renderedContent,
                        'status' => 'pending',
                        'created_user_id' => $userId,
                    ]);

                    SendMailJob::dispatch([
                        'email' => $recipientEmail,
                        'cc_email' => $cc,
                        'subject' => $renderedSubject,
                        'content' => $renderedContent,
                        'attachments' => $runtimeAttachments,
                        'child_id' => null,
                        'teacher_id' => $teacher->id,
                        'ref_no' => $refNo ?? 'teacher_bulk_email',
                        'email_log_uuid' => $log->uuid,
                        'email_log_channel' => EmailLogRouter::CHANNEL_TEACHER,
                        'user_id' => $userId,
                    ]);

                    $createdLogs[] = $log;
                }
            }

            // Case C: Direct 'to' Email Addresses -> system_email_logs
            elseif (! empty($toEmails)) {
                foreach ($toEmails as $recipientEmail) {
                    $variables = array_merge([
                        'EMAIL' => $recipientEmail,
                        'COPY_YEAR' => now()->year,
                    ], $extraPlaceholders);

                    $renderedSubject = EmailHelper::renderTemplate($baseSubject, $variables);
                    $renderedContent = EmailHelper::renderTemplate($baseContent, $variables);

                    if ($wrapLayout && ! preg_match('/<!DOCTYPE\s+html/i', $renderedContent) && ! preg_match('/<html[\s>]/i', $renderedContent)) {
                        $renderedContent = EmailHelper::wrapInEmailTemplate($renderedContent);
                    }

                    $log = SystemEmailLog::create([
                        'to_email' => $recipientEmail,
                        'cc_email' => is_array($cc) ? implode(', ', $cc) : $cc,
                        'subject' => $renderedSubject,
                        'ref_no' => $refNo ?? 'custom',
                        'mail_type' => $refNo ?? 'custom',
                        'html_content' => $renderedContent,
                        'status' => 'pending',
                        'created_user_id' => $userId,
                    ]);

                    SendMailJob::dispatch([
                        'email' => $recipientEmail,
                        'cc_email' => $cc,
                        'subject' => $renderedSubject,
                        'content' => $renderedContent,
                        'attachments' => $runtimeAttachments,
                        'child_id' => null,
                        'ref_no' => $refNo ?? 'custom',
                        'email_log_uuid' => $log->uuid,
                        'email_log_channel' => EmailLogRouter::CHANNEL_SYSTEM,
                        'user_id' => $userId,
                    ]);

                    $createdLogs[] = $log;
                }
            }

            if (empty($createdLogs)) {
                return [
                    'success' => false,
                    'error' => 'No valid recipients resolved or email addresses found.',
                ];
            }

            return [
                'success' => true,
                'count' => count($createdLogs),
                'logs' => $createdLogs,
            ];
        } catch (\Throwable $e) {
            Log::error('EmailLog::sendMail failed', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
