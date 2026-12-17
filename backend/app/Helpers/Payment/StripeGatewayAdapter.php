<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentIntent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeGatewayAdapter implements PaymentGatewayInterface
{
    public function getName(): string
    {
        return 'stripe';
    }

    public function __construct()
    {
        Stripe::setApiKey(config('services.stripe.secret_key'));
    }

    public function createPayment(PaymentIntent $intent, array $context): array
    {
        $child = $intent->child;
        $childData = is_array($child?->child_data) ? $child->child_data : [];

        $amountInCents = (int) round($intent->expected_amount * 100);
        $email = $context['email'] ?? '';
        $parentName = $context['parent_name'] ?? '';
        $childName = $child?->child_name ?? 'Unknown';
        $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? 'Sacrament';
        $paymentMethod = $context['payment_method'] ?? 'card';
        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');

        $paymentMethodTypes = $paymentMethod === 'direct_debit'
            ? ['sepa_debit']
            : ['card'];

        $session = Session::create([
            'payment_method_types' => $paymentMethodTypes,
            'customer_email' => $email,
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => strtolower($intent->currency),
                        'unit_amount' => $amountInCents,
                        'product_data' => [
                            'name' => "Voluntary Contribution - {$sacramentType}",
                            'description' => "Registration for {$childName}",
                        ],
                    ],
                    'quantity' => 1,
                ],
            ],
            'mode' => 'payment',
            'success_url' => "{$frontendUrl}/contribution/success?ref={$intent->unique_reference}&session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$frontendUrl}/contribution/cancel?ref={$intent->unique_reference}",
            'metadata' => [
                'payment_intent_reference' => $intent->unique_reference,
                'child_id' => $intent->child_id,
                'churches_id' => $intent->churches_id,
                'parent_name' => $parentName,
                'child_name' => $childName,
                'sacrament_type' => $sacramentType,
                'amount' => $intent->expected_amount,
                'base_amount' => $context['base_amount'] ?? $intent->expected_amount,
                'service_charge' => $intent->handling_fee,
                'payment_method' => $paymentMethod,
            ],
        ], ['idempotency_key' => $intent->unique_reference]);

        return [
            'session_id' => $session->id,
            'url' => $session->url,
            'gateway_transaction_id' => $session->id,
        ];
    }

    public function verifyCallback(Request $request): bool
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        if (! $sigHeader) {
            Log::warning('Stripe webhook received without signature');

            return false;
        }

        $webhookSecret = config('services.stripe.webhook_secret');
        if (! $webhookSecret) {
            Log::warning('Stripe webhook secret not configured');

            return false;
        }

        try {
            Webhook::constructEvent($payload, $sigHeader, $webhookSecret);

            return true;
        } catch (SignatureVerificationException $e) {
            Log::error('Stripe webhook signature verification failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('Stripe webhook error', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function normalizeCallback(Request $request): ?PaymentResult
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            Log::error('Stripe webhook payload is not valid JSON');

            return null;
        }

        $type = $payload['type'] ?? '';
        $object = $payload['data']['object'] ?? [];

        if (empty($object)) {
            Log::error('Stripe webhook payload missing data.object', ['type' => $type]);

            return null;
        }

        $paymentIntentRef = $object['metadata']['payment_intent_reference'] ?? null;
        $gatewayTxnId = $object['id'] ?? 'unknown';
        $currency = strtoupper($object['currency'] ?? 'eur');

        // amount_total is on Checkout Session; amount (in cents) is on PaymentIntent
        $amount = isset($object['amount_total'])
            ? ($object['amount_total'] ?? 0) / 100
            : ($object['amount'] ?? 0) / 100;

        $raw = [
            'type' => $type,
            'session_id' => $object['id'] ?? null,
            'payment_status' => $object['payment_status'] ?? null,
            'status' => $object['status'] ?? null,
            'metadata' => $object['metadata'] ?? null,
        ];

        switch ($type) {
            case 'checkout.session.completed':
                if (($object['payment_status'] ?? '') === 'paid') {
                    return PaymentResult::approved($gatewayTxnId, $amount, $currency, $raw);
                }

                return PaymentResult::waiting($gatewayTxnId, $amount, $currency, $raw);

            case 'payment_intent.succeeded':
                return PaymentResult::approved($gatewayTxnId, $amount, $currency, $raw);

            case 'payment_intent.payment_failed':
                return PaymentResult::failed(
                    $gatewayTxnId,
                    $amount,
                    $currency,
                    'payment_failed',
                    'Payment was declined by the bank or card issuer.',
                    $raw
                );

            default:
                Log::info('Unhandled Stripe event type', ['type' => $type]);

                return PaymentResult::waiting($gatewayTxnId, $amount, $currency, $raw);
        }
    }

    public function queryPayment(string $transactionId): ?PaymentResult
    {
        try {
            $session = Session::retrieve([
                'id' => $transactionId,
                'expand' => ['payment_intent'],
            ]);

            $amount = ($session->amount_total ?? 0) / 100;
            $currency = strtoupper($session->currency ?? 'eur');
            $status = $session->payment_status ?? 'unpaid';

            $raw = [
                'session_id' => $session->id,
                'payment_status' => $status,
                'status' => $session->status,
            ];

            if ($status === 'paid') {
                return PaymentResult::approved($transactionId, $amount, $currency, $raw);
            }

            return PaymentResult::waiting($transactionId, $amount, $currency, $raw);
        } catch (ApiErrorException $e) {
            Log::error('Failed to query Stripe payment', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}