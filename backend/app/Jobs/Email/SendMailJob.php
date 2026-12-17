<?php

namespace App\Jobs\Email;

use App\Helpers\Common;
use App\Jobs\Pdf\GeneratePdfJob;
use App\Services\Email\EmailLogRouter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMailJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public $timeout = 120;

    public $uniqueFor = 300;

    public function __construct(
        public array $options
    ) {}

    public function uniqueId(): string
    {
        return hash('sha256', json_encode([
            $this->options['email'] ?? '',
            $this->options['subject'] ?? '',
            $this->options['child_id'] ?? '',
            $this->options['ref_no'] ?? '',
            $this->options['email_log_uuid'] ?? '',
        ]));
    }

    public function handle(): void
    {
        $options = $this->options;

        try {
            $attachments = $options['attachments'] ?? [];

            if (! empty($options['pdf_html']) && ! empty($options['pdf_path'])) {
                $dir = dirname($options['pdf_path']);
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                Pdf::loadHTML($options['pdf_html'])
                    ->setPaper($options['pdf_paper'] ?? 'a4', $options['pdf_orientation'] ?? 'landscape')
                    ->save($options['pdf_path']);
                if (file_exists($options['pdf_path']) && ! in_array($options['pdf_path'], $attachments, true)) {
                    $attachments[] = $options['pdf_path'];
                }
            }

            if (! empty($options['generate_pdf']) && is_array($options['generate_pdf'])) {
                $pdfSpec = $options['generate_pdf'];
                $targetPath = $pdfSpec['path'] ?? null;
                if ($targetPath && ! file_exists($targetPath)) {
                    GeneratePdfJob::dispatchSync(
                        type: $pdfSpec['type'],
                        childId: (int) $pdfSpec['child_id'],
                        receiptUuid: $pdfSpec['receipt_uuid'] ?? null,
                    );
                }
                if ($targetPath && file_exists($targetPath) && ! in_array($targetPath, $attachments, true)) {
                    $attachments[] = $targetPath;
                }
            }

            $mailOptions = [
                'email' => $options['email'],
                'cc_email' => $options['cc_email'] ?? null,
                'subject' => $options['subject'],
                'content' => $options['content'],
                'attachments' => $attachments,
                'child_id' => $options['child_id'] ?? null,
                'teacher_id' => $options['teacher_id'] ?? null,
                'ref_no' => $options['ref_no'] ?? null,
                'email_log_uuid' => $options['email_log_uuid'] ?? null,
                'email_log_channel' => $options['email_log_channel'] ?? null,
            ];

            if (isset($options['from_email']) && isset($options['from_name'])) {
                $mailOptions['from_email'] = $options['from_email'];
                $mailOptions['from_name'] = $options['from_name'];
            }

            Common::sendMail($mailOptions);

            if (! empty($options['cleanup_attachments'])) {
                foreach ($attachments as $attachment) {
                    if (is_string($attachment) && file_exists($attachment)) {
                        @unlink($attachment);
                    }
                }
            }

            Log::info('Email sent successfully', [
                'to' => $options['email'],
                'ref_no' => $options['ref_no'] ?? null,
            ]);
        } catch (Throwable $e) {
            if (! empty($options['email_log_uuid'])) {
                $log = EmailLogRouter::findByUuid(
                    $options['email_log_uuid'],
                    $options['email_log_channel'] ?? null
                );
                if ($log) {
                    $log->update([
                        'status' => 'failed',
                        'error_message' => $e->getMessage(),
                    ]);
                }
            }

            Log::error('Email sending failed', [
                'to' => $options['email'],
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        // Ensure the EmailLog is marked as failed on permanent failure
        if (! empty($this->options['email_log_uuid'])) {
            try {
                $log = EmailLogRouter::findByUuid(
                    $this->options['email_log_uuid'],
                    $this->options['email_log_channel'] ?? null
                );
                if ($log && $log->status !== 'failed') {
                    $log->update([
                        'status' => 'failed',
                        'error_message' => mb_substr($e->getMessage(), 0, 1000),
                    ]);
                }
            } catch (\Exception $ex) {
                Log::error('Failed to update EmailLog in SendMailJob::failed()', [
                    'email_log_uuid' => $this->options['email_log_uuid'],
                    'error' => $ex->getMessage(),
                ]);
            }
        }

        Log::error('SendMailJob failed permanently', [
            'options' => $this->options,
            'error' => $e->getMessage(),
        ]);
    }
}
