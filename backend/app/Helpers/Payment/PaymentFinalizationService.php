<?php

namespace App\Helpers\Payment;

use App\Enums\ContributionStatus;
use App\Events\Receipt\ReceiptIssued;
use App\Models\Child\Receipt;
use App\Models\Payment\PaymentIntent;
use Illuminate\Database\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentFinalizationService
{
    public function __construct(
        protected PaymentIntentService $intentService,
        protected PaymentErrorService $errorService,
    ) {}

    public function finalize(PaymentResult $result, ?string $intentReference = null): FinalizationResult
    {
        DB::beginTransaction();

        try {
            $intent = $this->resolveIntent($result, $intentReference);

            if (! $intent) {
                DB::rollBack();
                $this->errorService->record([
                    'error_code' => 'intent_not_found',
                    'error_message' => 'Payment intent not found for callback.',
                    'gateway' => $result->rawResponse['gateway'] ?? ($result->gatewayTransactionId ? 'stripe' : null),
                    'gateway_transaction_id' => $result->gatewayTransactionId,
                    'raw_response' => $result->rawResponse,
                ]);

                return FinalizationResult::invalidPayment();
            }

            // Lock the intent row to prevent concurrent finalization
            $lockedIntent = PaymentIntent::lockForUpdate()->find($intent->id);

            if (! $lockedIntent) {
                DB::rollBack();

                return FinalizationResult::invalidPayment();
            }

            if ($lockedIntent->status === 'completed') {
                DB::rollBack();

                return FinalizationResult::alreadyProcessed();
            }

            if (! $lockedIntent->isPayable()) {
                DB::rollBack();

                return FinalizationResult::rejected('Payment intent is not in a payable state.');
            }

            // Verify amount (throws on mismatch — no DB writes)
            $this->verifyAmount($lockedIntent, $result);

            if ($result->isFailed()) {
                $this->intentService->markFailed($lockedIntent, $result->rawResponse);
                $this->errorService->record([
                    'churches_id' => $lockedIntent->churches_id,
                    'payment_intent_id' => $lockedIntent->id,
                    'child_id' => $lockedIntent->child_id,
                    'gateway' => $lockedIntent->gateway,
                    'gateway_transaction_id' => $result->gatewayTransactionId,
                    'error_code' => $result->errorCode ?? 'gateway_declined',
                    'error_message' => $result->errorMessage ?? 'Payment was declined.',
                    'raw_response' => $result->rawResponse,
                ]);
                DB::commit();

                return FinalizationResult::failed($result->errorCode, $result->errorMessage);
            }

            if ($result->isWaiting()) {
                $this->intentService->markWaiting($lockedIntent, $result->gatewayTransactionId);
                DB::commit();

                return FinalizationResult::waiting();
            }

            if (! $result->isSuccessful()) {
                DB::rollBack();

                return FinalizationResult::rejected('Unexpected payment status.');
            }

            // Check for existing receipt (double-webhook guard)
            $existingReceipt = Receipt::where('payment_intent_id', $lockedIntent->id)
                ->where('status', 'completed')
                ->first();

            if ($existingReceipt) {
                DB::rollBack();

                return FinalizationResult::alreadyProcessed();
            }

            $receipt = $this->createReceipt($lockedIntent, $result);
            $this->updateChildStatus($lockedIntent);
            $this->intentService->markCompleted($lockedIntent, $result->gatewayTransactionId, $result->rawResponse);

            DB::commit();

            // ReceiptObserver::completeEnrolment() already dispatches ReceiptIssued via DB::afterCommit().
            return FinalizationResult::success($receipt);
        } catch (\DomainException $e) {
            DB::rollBack();
            Log::warning('Payment finalization rejected', [
                'reference' => $intentReference,
                'error' => $e->getMessage(),
            ]);

            return FinalizationResult::rejected($e->getMessage());
        } catch (QueryException|ConnectionException $e) {
            DB::rollBack();
            Log::error('Payment finalization transient error (propagating for gateway retry)', [
                'reference' => $intentReference,
                'gateway_txn_id' => $result->gatewayTransactionId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Payment finalization failed', [
                'reference' => $intentReference,
                'gateway_txn_id' => $result->gatewayTransactionId,
                'error' => $e->getMessage(),
            ]);
            try {
                $this->errorService->record([
                    'error_code' => 'database_failure',
                    'error_message' => $e->getMessage(),
                    'raw_response' => $result->rawResponse,
                ]);
            } catch (\Exception $recordEx) {
                Log::error('Failed to record payment error', ['error' => $recordEx->getMessage()]);
            }

            return FinalizationResult::error($e->getMessage());
        }
    }

    protected function resolveIntent(PaymentResult $result, ?string $intentReference): ?PaymentIntent
    {
        if ($intentReference) {
            $intent = $this->intentService->findByReference($intentReference);
            if ($intent) {
                return $intent;
            }
        }

        if ($result->gatewayTransactionId) {
            $intent = PaymentIntent::where('gateway_transaction_id', $result->gatewayTransactionId)->first();
            if ($intent) {
                return $intent;
            }

            return $this->intentService->findByGatewayTransactionId('stripe', $result->gatewayTransactionId);
        }

        return null;
    }

    protected function verifyAmount(PaymentIntent $intent, PaymentResult $result): void
    {
        $expected = (float) $intent->expected_amount;
        $actual = (float) $result->amount;

        if (abs($expected - $actual) > 0.01) {
            throw new \DomainException("Amount mismatch: expected {$expected}, got {$actual}.");
        }
    }

    protected function createReceipt(PaymentIntent $intent, PaymentResult $result): Receipt
    {
        $child = $intent->child;
        $childData = is_array($child?->child_data) ? $child->child_data : [];

        $serviceCharge = (float) ($intent->service_charge ?? $intent->handling_fee ?? 0);
        $baseAmount = max(0, round((float) $intent->expected_amount - $serviceCharge, 2));

        return Receipt::create([
            'churches_id' => $intent->churches_id ?? $child?->churches_id,
            'child_id' => $intent->child_id,
            'email' => $intent->metadata['email'] ?? '',
            // Main payment records the base amount; the online service charge is tracked separately.
            'amount' => $baseAmount,
            'base_amount' => $baseAmount,
            'service_charge' => $serviceCharge,
            'payment_type' => 'voluntary_contribution',
            'payment_method' => $intent->metadata['payment_method'] ?? ($intent->gateway === 'aib' ? 'card' : 'stripe'),
            'status' => 'completed',
            'is_voluntary' => true,
            'payment_gateway' => $intent->gateway,
            'gateway_reference' => $result->gatewayTransactionId,
            'payment_intent_id' => $intent->id,
            'contribution_token' => Str::uuid()->toString(),
            'paid_at' => now(),
            // Online payments carry no notes in payment history.
            'notes' => null,
        ]);
    }

    protected function updateChildStatus(PaymentIntent $intent): void
    {
        if (! $intent->child_id) {
            return;
        }

        $child = $intent->child;
        if ($child) {
            $child->contribution_status = ContributionStatus::Completed->value;
            $child->save();
        }
    }

    protected function sendConfirmation(Receipt $receipt, PaymentIntent $intent): void
    {
        $child = $intent->child;
        if ($child) {
            event(new ReceiptIssued($receipt, $child));
        }
    }
}
