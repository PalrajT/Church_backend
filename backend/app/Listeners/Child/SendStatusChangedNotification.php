<?php

namespace App\Listeners\Child;

use App\Enums\ChildStatus;
use App\Events\Child\ChildStatusChanged;
use App\Models\Child\EmailLog;
use App\Services\Email\EmailService;
use Illuminate\Support\Facades\Log;

class SendStatusChangedNotification
{
    public function handle(ChildStatusChanged $event): void
    {
        $child = $event->child;
        $childData = is_array($child->child_data) ? $child->child_data : [];

        // Check if status needs to be updated on child model
        if ($event->updateStatus && $child->status !== $event->newStatus) {
            $child->status = $event->newStatus;
            $child->saveQuietly();
        }

        // Resolve template ref based on lifecycle status and conditions
        $newStatusEnum = ChildStatus::tryFrom($event->newStatus);
        if (! $newStatusEnum) {
            Log::info('No matching status enum for status notification', [
                'child_id' => $child->id,
                'new_status' => $event->newStatus,
            ]);

            return;
        }

        $templateRef = $newStatusEnum->templateRef($childData, $child->churches_id);

        if (! $templateRef) {
            Log::info('No email template mapped for status transition', [
                'child_id' => $child->id,
                'new_status' => $event->newStatus,
            ]);

            return;
        }

        // Idempotency check: avoid double-sending the same template - 30 seconds
        $recentLog = EmailLog::where('child_id', $child->id)
            ->where('ref_no', $templateRef->value)
            ->where('created_at', '>=', now()->subSeconds(30))
            ->exists();

        if ($recentLog) {
            Log::info('Skipping duplicate status notification email', [
                'child_id' => $child->id,
                'template_ref' => $templateRef->value,
            ]);

            return;
        }

        // Send template email
        try {
            EmailService::sendTemplate($templateRef->value, [
                'child' => $child,
            ]);

            Log::info('Status change email notification dispatched', [
                'child_id' => $child->id,
                'status' => $event->newStatus,
                'template_ref' => $templateRef->value,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send status change email', [
                'child_id' => $child->id,
                'template_ref' => $templateRef->value,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
