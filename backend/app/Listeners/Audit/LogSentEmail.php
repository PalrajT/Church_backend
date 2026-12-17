<?php

namespace App\Listeners\Audit;

use App\Helpers\Common;
use App\Services\Email\EmailLogRouter;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

class LogSentEmail
{
    public function handle(MessageSent $event): void
    {
        try {
            $message = $event->message;

            $recipients = [
                'to' => collect($message->getTo())->map(fn ($address) => $address->getAddress())->toArray(),
                'cc' => collect($message->getCc())->map(fn ($address) => $address->getAddress())->toArray(),
                'bcc' => collect($message->getBcc())->map(fn ($address) => $address->getAddress())->toArray(),
            ];

            // Get metadata from Common helper (set before mail was sent)
            $metadata = Common::getPendingMailMetadata();
            $channel = EmailLogRouter::channelForOptions($metadata);
            $logModelClass = EmailLogRouter::modelForChannel($channel);

            $messageId = isset($event->sent) ? $event->sent->getMessageId() : ($message->getHeaders()->get('Message-ID')?->getBodyAsString() ?? null);
            if ($messageId && EmailLogRouter::messageIdExists($messageId, $channel)) {
                return;
            }

            if (! empty($metadata['email_log_uuid'])) {
                $log = EmailLogRouter::findByUuid($metadata['email_log_uuid'], $channel);
                if ($log) {
                    $log->update([
                        'message_id' => $messageId,
                        'status' => 'sent',
                    ]);

                    Log::info('Email logged (updated) via MessageSent event', [
                        'subject' => $message->getSubject(),
                        'to' => $recipients['to'],
                    ]);

                    return;
                }
            }

            // Additional deduplication: check if a log already exists for this recipient + subject + recent time window
            $toEmail = $recipients['to'][0] ?? null;
            $subject = $message->getSubject();
            if ($toEmail && $subject) {
                $recentLog = $logModelClass::where('to_email', $toEmail)
                    ->where('subject', $subject)
                    ->where('created_at', '>=', now()->subMinutes(5))
                    ->where('status', 'sent')
                    ->exists();
                if ($recentLog) {
                    Log::info('Skipping duplicate email log entry', [
                        'subject' => $subject,
                        'to' => $toEmail,
                    ]);

                    return;
                }
            }

            EmailLogRouter::createLog([
                'message_id' => $messageId,
                'subject' => $message->getSubject(),
                'recipients' => $recipients,
                'to_email' => $recipients['to'][0] ?? null,
                'cc_email' => $recipients['cc'][0] ?? null,
                'html_content' => $message->getHtmlBody() ?? $message->getTextBody(),
                'child_id' => $metadata['child_id'] ?? null,
                'teacher_id' => $metadata['teacher_id'] ?? null,
                'ref_no' => $metadata['ref_no'] ?? null,
                'mail_type' => $metadata['ref_no'] ?? 'template',
                'status' => 'sent',
            ], $metadata);

            Log::info('Email logged via MessageSent event', [
                'subject' => $message->getSubject(),
                'to' => $recipients['to'],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to log email via MessageSent event', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
