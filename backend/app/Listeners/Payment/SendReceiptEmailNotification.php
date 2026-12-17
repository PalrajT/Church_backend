<?php

namespace App\Listeners\Payment;

use App\Enums\EmailTemplateRef;
use App\Events\Receipt\ReceiptIssued;
use App\Models\Child\EmailLog;
use App\Services\Email\EmailService;
use Illuminate\Support\Facades\Log;

class SendReceiptEmailNotification
{
    public function handle(ReceiptIssued $event): void
    {
        $receipt = $event->receipt;
        $child = $event->child;

        if ($receipt->status !== 'completed' || ! $child) {
            return;
        }

        // Never send payment receipt emails for fee waivers
        if ($receipt->payment_type === 'fee_waiver' || strtolower($receipt->payment_method ?? '') === 'fee waiver') {
            return;
        }

        // Idempotency check: don't double-send payment receipt for the same receipt
        $alreadySent = EmailLog::where('child_id', $child->id)
            ->where('ref_no', EmailTemplateRef::ContributionInvoice->value)
            ->where(function ($q) use ($receipt) {
                $q->where('html_content', 'LIKE', '%'.$receipt->uuid.'%')
                    ->orWhere('created_at', '>=', now()->subMinutes(2));
            })
            ->exists();

        if ($alreadySent) {
            Log::info('Payment receipt email already sent recently, skipping', [
                'receipt_id' => $receipt->id,
                'child_id' => $child->id,
            ]);

            return;
        }

        try {
            EmailService::sendTemplate(
                EmailTemplateRef::ContributionInvoice->value,
                [
                    'child' => $child,
                    'receipt' => $receipt,
                ]
            );

            Log::info('Payment receipt email (ETMPL 128) dispatched', [
                'receipt_id' => $receipt->id,
                'child_id' => $child->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send payment receipt email (ETMPL 128)', [
                'receipt_id' => $receipt->id,
                'child_id' => $child->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
