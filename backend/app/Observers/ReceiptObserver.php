<?php

namespace App\Observers;

use App\Enums\EnrolmentFormStatus;
use App\Events\Receipt\ReceiptIssued;
use App\Models\Child\Receipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Payment is the completion signal for the Enrolment Form workflow.
 * One choke point covering every completed-receipt path (gateway,
 * webhook, manual admin receipt). Children outside the workflow
 * (Pay Now / no payment choice) are left untouched.
 */
class ReceiptObserver
{
    public function created(Receipt $receipt): void
    {
        $this->completeEnrolment($receipt);
    }

    public function updated(Receipt $receipt): void
    {
        if (! $receipt->wasChanged('status')) {
            return;
        }

        $this->completeEnrolment($receipt);
    }

    private function completeEnrolment(Receipt $receipt): void
    {
        if ($receipt->status !== 'completed' || ! $receipt->child_id) {
            return;
        }

        // Fee waivers are administrative adjustments, not parent payments:
        // do not mark enrolment form completed and do not send payment receipt email.
        if ($receipt->payment_type === 'fee_waiver' || strtolower($receipt->payment_method ?? '') === 'fee waiver') {
            return;
        }

        $child = $receipt->child;
        if (! $child) {
            return;
        }

        try {
            $child->transitionEnrolmentStatus(EnrolmentFormStatus::Completed);
        } catch (\Exception $e) {
            // Never fail a payment because of a tray status update.
            Log::error('Failed to mark enrolment form completed after payment', [
                'receipt_id' => $receipt->id,
                'child_id' => $receipt->child_id,
                'error' => $e->getMessage(),
            ]);
        }

        // Trigger ReceiptIssued event for payment receipt email (ETMPL 128) after transaction commits
        DB::afterCommit(function () use ($receipt, $child) {
            try {
                event(new ReceiptIssued($receipt, $child));
            } catch (\Exception $e) {
                Log::warning('Failed to dispatch ReceiptIssued event from ReceiptObserver', [
                    'receipt_id' => $receipt->id,
                    'child_id' => $receipt->child_id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
