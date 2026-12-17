<?php

namespace App\Http\Controllers\Public;

use App\Enums\ContributionStatus;
use App\Enums\EmailTemplateRef;
use App\Helpers\ApiResponse;
use App\Helpers\Token;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\Child\PaymentVerification;
use App\Models\Child\Receipt;
use App\Models\Payment\PaymentIntent;
use App\Models\Settings\Configuration;
use App\Helpers\EmailHelper as EmailService;
use App\Helpers\Payment\PaymentFinalizationService;
use App\Helpers\Payment\PaymentGatewayInterface;
use App\Helpers\Payment\PaymentGatewayManager;
use App\Helpers\Payment\PaymentIntentService;
use App\Helpers\Payment\PaymentLinkService;
use App\Helpers\Payment\PaymentResult;
use Illuminate\Database\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent as StripePaymentIntent;

class PaymentController extends Controller
{
    public ?PaymentGatewayInterface $gateway = null;
    public ?PaymentGatewayInterface $stripeAdapter = null;
    public ?PaymentIntentService $intentService = null;
    public ?PaymentFinalizationService $finalizationService = null;
    public ?PaymentLinkService $linkService = null;
    public ?PaymentGatewayManager $gatewayManager = null;

    public function __construct(
        ?PaymentGatewayInterface $gateway = null,
        ?PaymentIntentService $intentService = null,
        ?PaymentFinalizationService $finalizationService = null,
        ?PaymentLinkService $linkService = null,
        ?PaymentGatewayManager $gatewayManager = null,
    ) {
        $this->gateway = $gateway ?? app(PaymentGatewayInterface::class);
        $this->stripeAdapter = $gateway ?? app(PaymentGatewayInterface::class);
        $this->intentService = $intentService ?? app(PaymentIntentService::class);
        $this->finalizationService = $finalizationService ?? app(PaymentFinalizationService::class);
        $this->linkService = $linkService ?? app(PaymentLinkService::class);
        $this->gatewayManager = $gatewayManager ?? app(PaymentGatewayManager::class);
    }

    /**
     * Get service charge configuration, cached per church or global.
     */
    protected function getServiceChargeConfig(?int $churchId = null): array
    {
        $cacheKey = 'service_charge_config_'.($churchId ?? 'default');
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && isset($cached['value'])) {
            return $cached;
        }

        // Cache miss, incomplete object or invalid type - fetch fresh from DB
        $query = Configuration::withoutGlobalScopes();
        $config = null;

        if ($churchId) {
            $config = (clone $query)->where('churches_id', $churchId)
                ->where(function ($q) {
                    $q->where('type', 'Service Charges')
                        ->orWhere('type', 'like', '%service%')
                        ->orWhere('type', 'like', '%charge%');
                })
                ->first();

            if (! $config) {
                $config = (clone $query)->where('churches_id', $churchId)->first();
            }
        }

        if (! $config) {
            $config = (clone $query)
                ->where(function ($q) {
                    $q->where('type', 'Service Charges')
                        ->orWhere('type', 'like', '%service%')
                        ->orWhere('type', 'like', '%charge%');
                })
                ->first();
        }

        if (! $config) {
            $config = Configuration::withoutGlobalScopes()->first();
        }

        $data = [
            'value' => $config ? (float) ($config->value ?? 0) : 5.0,
            'percentage_amount' => $config ? (string) ($config->percentage_amount ?? 'amount') : 'amount',
        ];

        Cache::put($cacheKey, $data, 3600);

        return $data;
    }

    /**
     * Calculate service charge from fee configuration.
     * Uses caching to avoid repeated DB queries on every payment request.
     */
    protected function calculateServiceCharge(float $amount, ?int $churchId = null): array
    {
        $config = $this->getServiceChargeConfig($churchId);

        $serviceCharge = 0;

        if ((float) ($config['value'] ?? 0) > 0) {
            $serviceCharge = ($config['percentage_amount'] ?? '') === 'percentage'
                ? round($amount * (float) $config['value'] / 100, 2)
                : (float) $config['value'];
        }

        return [
            'base_amount' => $amount,
            'service_charge' => $serviceCharge,
            'total' => round($amount + $serviceCharge, 2),
        ];
    }

    /**
     * Get registration fees from child data (server-side only).
     * Never trust client-side amounts for payment processing.
     */
    private function calculateChildBalance(Child $child): array
    {
        $summary = $child->paymentSummary();

        return $summary + ['has_paid' => $summary['status'] === 'paid'];
    }

    protected function getRegistrationFees(Child $child): float
    {
        $calc = $this->calculateChildBalance($child);
        $amount = $calc['due'];

        // Enforce minimum Stripe amount if there is still a balance
        if ($amount > 0 && $amount < 1) {
            $amount = 1;
        }

        return $amount;
    }

    /**
     * Clean up a failed PaymentIntent to prevent orphaned records.
     */
    protected function cleanupFailedIntent(?PaymentIntent $intent, string $errorMessage): void
    {
        if (! $intent || ! $intent->exists) {
            return;
        }

        try {
            $this->intentService->markFailed($intent, ['error' => $errorMessage]);
        } catch (\Exception $cleanupEx) {
            Log::warning('Failed to clean up orphaned PaymentIntent', [
                'intent_id' => $intent->id,
                'error' => $cleanupEx->getMessage(),
            ]);
        }
    }

    /**
     * POST /api/v1/public/payment/verify-email
     *
     * Verify email against child record.
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        $request->validate([
            'child_id' => 'required_without:uuid|nullable',
            'uuid' => 'required_without:child_id|nullable|string',
            'email' => 'required|email',
        ]);

        $child = null;
        if ($request->filled('child_id')) {
            $child = Child::find($request->child_id);
        }
        if (! $child && $request->filled('uuid')) {
            $child = Child::where('uuid', $request->uuid)->first();
        }

        if (! $child) {
            return response()->json([
                'success' => false,
                'message' => 'Registration not found.',
            ], 404);
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $registeredEmail = $childData['email_address'] ?? $childData['email'] ?? $childData['parent_email'] ?? $childData['email_id'] ?? null;

        if (! $registeredEmail || strtolower(trim($request->email)) !== strtolower(trim($registeredEmail))) {
            return response()->json([
                'success' => false,
                'message' => 'The email address does not match our registration records. Please check and try again.',
            ], 422);
        }

        $verification = PaymentVerification::createVerification($child->id, $request->email);
        $token = $this->linkService->generateToken($child->id, $child->churches_id ?? 1);

        return response()->json([
            'success' => true,
            'message' => 'Email verified successfully.',
            'token' => $token,
            'payment_token' => $token,
            'verification_token' => $verification->token,
        ]);
    }

    /**
     * POST /api/v1/public/payment/check-verification
     */
    public function checkVerification(Request $request): JsonResponse
    {
        $request->validate([
            'child_id' => 'required|exists:children,id',
            'token' => 'required|string',
        ]);

        $verification = PaymentVerification::where('child_id', $request->child_id)
            ->where('token', $request->token)
            ->first();

        $isVerified = $verification && $verification->isValid();

        return response()->json([
            'success' => true,
            'verified' => $isVerified,
        ]);
    }

    /**
     * POST /api/v1/public/payment/create-session
     *
     * Creates a payment intent and Stripe Checkout Session.
     * Amount is calculated server-side from child_data — never trusted from client.
     */
    public function createCheckoutSession(Request $request): JsonResponse
    {
        $request->validate([
            'child_id' => 'required|exists:children,id',
            'email' => 'required|email',
            'parent_name' => 'required|string|max:255',
            'payment_method' => 'required|string|in:card,direct_debit,bank_transfer',
        ]);

        $child = Child::find($request->child_id);
        if (! $child) {
            return response()->json([
                'success' => false,
                'message' => 'Child record not found.',
            ], 404);
        }

        // Check if payment is already completed
        $balanceInfo = $this->calculateChildBalance($child);
        if ($balanceInfo['due'] <= 0) {
            return response()->json([
                'success' => false,
                'already_paid' => true,
                'has_paid' => true,
                'message' => 'Already paid.',
            ], 422);
        }

        // Authorize child access via payment token and/or registered parent email before processing payment
        if ($authError = $this->authorizePaymentChild($request, $child)) {
            return $authError;
        }

        // Bank transfer: create pending receipt and return bank details
        if ($request->payment_method === 'bank_transfer') {
            return $this->handleBankTransfer($request, $child);
        }

        // Calculate amount entirely server-side from child record
        $amount = $this->getRegistrationFees($child);
        $fees = $this->calculateServiceCharge($amount, $child->churches_id);

        $requestedGateway = $request->input('gateway');
        $gateway = $requestedGateway
            ? $this->gatewayManager->driver($requestedGateway)
            : $this->gatewayManager->getGatewayForChurch($child->churches_id);

        try {
            // Create payment intent
            $intent = $this->intentService->create([
                'churches_id' => $child->churches_id ?? 1,
                'child_id' => $child->id,
                'expected_amount' => $fees['total'],
                'currency' => 'EUR',
                'handling_fee' => $fees['service_charge'],
                'service_charge' => $fees['service_charge'],
                'gateway' => $gateway->getName(),
                'metadata' => [
                    'email' => $request->email,
                    'parent_name' => $request->parent_name,
                    'payment_method' => $request->payment_method,
                    'base_amount' => $fees['base_amount'],
                    'service_charge' => $fees['service_charge'],
                    'total' => $fees['total'],
                ],
            ]);

            // Create checkout session / payment request on the resolved gateway
            $result = $gateway->createPayment($intent, [
                'email' => $request->email,
                'parent_name' => $request->parent_name,
                'payment_method' => $request->payment_method,
                'base_amount' => $fees['base_amount'],
            ]);

            // Mark intent as pending
            $this->intentService->markPendingWithGatewayId($intent, $result['gateway_transaction_id']);

            return response()->json([
                'success' => true,
                'gateway' => $gateway->getName(),
                'session_id' => $result['session_id'] ?? $result['gateway_transaction_id'],
                'url' => $result['url'],
                'payment_reference' => $intent->unique_reference,
                'form_data' => $result['form_data'] ?? null,
                'page_html' => $result['page_html'] ?? null,
            ]);
        } catch (\Exception $e) {
            $this->cleanupFailedIntent($intent ?? null, $e->getMessage());

            Log::error('Failed to create payment session', [
                'child_id' => $request->child_id,
                'gateway' => $gateway->getName(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create payment session. Please try again.',
            ], 500);
        }
    }

    /**
     * Handle bank transfer: create a pending receipt and return bank details.
     */
    protected function handleBankTransfer(Request $request, Child $child): JsonResponse
    {
        // Calculate amount entirely server-side
        $amount = $this->getRegistrationFees($child);
        // Service charge applies to online payments only — bank transfer records the base amount.
        $fees = ['base_amount' => $amount, 'service_charge' => 0.0, 'total' => $amount];

        return DB::transaction(function () use ($request, $child, $fees) {
            $receipt = Receipt::create([
                'child_id' => $child->id,
                'email' => $request->email,
                'amount' => $fees['total'],
                'base_amount' => $fees['base_amount'],
                'service_charge' => $fees['service_charge'],
                'payment_type' => 'voluntary_contribution',
                'payment_method' => 'manual',
                'payment_gateway' => null,
                'status' => 'pending',
                'is_voluntary' => true,
                'contribution_token' => Str::uuid()->toString(),
                'notes' => "Parent: {$request->parent_name} | Bank Transfer",
            ]);

            $child->contribution_status = ContributionStatus::Pending->value;
            $child->save();

            return response()->json([
                'success' => true,
                'receipt' => [
                    'uuid' => $receipt->uuid,
                    'amount' => $receipt->amount,
                    'status' => $receipt->status,
                ],
                'bank_details' => [
                    'bank_name' => config('app.bank_name', 'Church Bank'),
                    'account_name' => config('app.bank_account_name', 'Church Account'),
                    'iban' => config('app.bank_iban', 'IE29AIBK93115212345678'),
                    'bic_swift' => config('app.bank_bic', 'AABOIE2DXXX'),
                    'reference' => $receipt->uuid,
                    'instructions' => 'Please include the reference number in your transfer.',
                ],
            ]);
        });
    }

    /**
     * POST /api/v1/public/payment/resolve
     *
     * Resolve payment token, UUID, or child ID and return child/payment context.
     */
    public function resolveToken(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'nullable|string',
            'uuid' => 'nullable|string',
            'child_id' => 'nullable',
            'continuation_token' => 'nullable|string',
        ]);

        $child = null;
        $isVerifiedCaller = false;
        $token = $request->input('token');

        if ($token) {
            $payload = $this->linkService->decryptToken($token);
            if ($payload) {
                $child = $this->linkService->resolveChild($payload);
                if ($child) {
                    $isVerifiedCaller = true;
                }
            }

            if (! $child) {
                $verification = PaymentVerification::where('token', $token)
                    ->where('expires_at', '>', now())
                    ->first();
                if ($verification) {
                    $child = $verification->child;
                    if ($child) {
                        $isVerifiedCaller = true;
                    }
                }
            }

            if (! $child) {
                $intent = PaymentIntent::where('unique_reference', $token)->first();
                if ($intent) {
                    $child = Child::find($intent->child_id);
                }
            }

            if (! $child && Str::isUuid($token)) {
                $child = Child::where('uuid', $token)->first();
            }
        }

        if (! $child && $request->filled('uuid') && Str::isUuid($request->input('uuid'))) {
            $child = Child::where('uuid', $request->input('uuid'))->first();
        }

        if (! $child) {
            return ApiResponse::send(422, null, 'Invalid or expired payment link.');
        }

        // Only grant PII and mint a payment token when the caller proved possession of a signed
        // payment/verification token or a valid scoped continuation token for this child.
        if (! $isVerifiedCaller && $child->uuid) {
            $continuationToken = $request->input('continuation_token') ?? $request->bearerToken();
            if ($continuationToken && Token::verifyContinuation($continuationToken, $child->uuid)) {
                $isVerifiedCaller = true;
            }
        }

        $calc = $this->calculateChildBalance($child);

        if (! $isVerifiedCaller) {
            $childData = is_array($child->child_data) ? $child->child_data : [];
            $baseFee = $calc['due'] > 0 ? $calc['due'] : $calc['invoice'];
            $fees = $this->calculateServiceCharge($baseFee, $child->churches_id);

            return response()->json([
                'success' => true,
                'already_paid' => $calc['has_paid'],
                'has_paid' => $calc['has_paid'],
                'requires_verification' => true,
                'child' => [
                    'id' => $child->id,
                    'churches_id' => $child->churches_id,
                    'child_name' => $child->child_name,
                    'parent_name' => null,
                    'email' => null,
                    'sacrament_type' => $childData['sacrament_type'] ?? $childData['registration_type'] ?? null,
                    'registration_fees' => $baseFee,
                    'base_amount' => $fees['base_amount'],
                    'service_charge' => $fees['service_charge'],
                    'total_amount' => $fees['total'],
                ],
                'token' => null,
                'payment_token' => null,
            ]);
        }

        $paymentToken = $this->linkService->generateToken($child->id, $child->churches_id ?? 1);

        if ($calc['has_paid']) {
            return response()->json([
                'success' => true,
                'already_paid' => true,
                'has_paid' => true,
                'requires_verification' => false,
                'child' => [
                    'id' => $child->id,
                    'child_name' => $child->child_name,
                ],
                'token' => $paymentToken,
                'payment_token' => $paymentToken,
            ]);
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $parentName = trim(($childData['father_first_name'] ?? '').' '.($childData['father_last_name'] ?? ''))
            ?: trim(($childData['mother_first_name'] ?? '').' '.($childData['mother_last_name'] ?? ''))
            ?: 'Parent';

        $baseFee = $calc['due'] > 0 ? $calc['due'] : $calc['invoice'];
        $fees = $this->calculateServiceCharge($baseFee, $child->churches_id);

        return response()->json([
            'success' => true,
            'already_paid' => false,
            'has_paid' => false,
            'requires_verification' => false,
            'child' => [
                'id' => $child->id,
                'churches_id' => $child->churches_id,
                'child_name' => $child->child_name,
                'parent_name' => $parentName,
                'email' => $childData['email_address'] ?? $childData['email'] ?? null,
                'sacrament_type' => $childData['sacrament_type'] ?? $childData['registration_type'] ?? null,
                'registration_fees' => $baseFee,
                'base_amount' => $fees['base_amount'],
                'service_charge' => $fees['service_charge'],
                'total_amount' => $fees['total'],
            ],
            'token' => $paymentToken,
            'payment_token' => $paymentToken,
        ]);
    }

    /**
     * POST /api/v1/public/payment/config
     *
     * Return gateway configuration (Stripe publishable key or AIB store info).
     */
    public function getPublishableKey(Request $request): JsonResponse
    {
        $churchId = $request->input('churches_id');
        $gateway = $this->gatewayManager->getGatewayForChurch($churchId ? (int) $churchId : null);

        if ($gateway->getName() === 'aib') {
            return response()->json([
                'success' => true,
                'gateway' => 'aib',
                'store_id' => config('services.aib.store_id'),
                'mode' => config('services.aib.mode', 'test'),
            ]);
        }

        $key = config('services.stripe.publishable_key');

        if (! $key) {
            return response()->json([
                'success' => false,
                'message' => 'Payment configuration not available.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'gateway' => 'stripe',
            'publishable_key' => $key,
        ]);
    }

    /**
     * POST /api/v1/public/payment/create-intent
     *
     * Creates a PaymentIntent and returns the client_secret for Stripe Elements.
     * Amount is calculated server-side from child_data — never trusted from client.
     */
    public function createPaymentIntent(Request $request): JsonResponse
    {
        $request->validate([
            'child_id' => 'required|exists:children,id',
            'email' => 'required|email',
            'parent_name' => 'required|string|max:255',
            'payment_method' => 'required|string|in:card,direct_debit',
        ]);

        $child = Child::find($request->child_id);
        if (! $child) {
            return response()->json([
                'success' => false,
                'message' => 'Child record not found.',
            ], 404);
        }

        // Check if payment is already completed
        $calc = $this->calculateChildBalance($child);
        if ($calc['has_paid']) {
            return response()->json([
                'success' => false,
                'already_paid' => true,
                'has_paid' => true,
                'message' => 'Already paid.',
            ], 422);
        }

        // Authorize child access via payment token and/or registered parent email
        if ($authError = $this->authorizePaymentChild($request, $child)) {
            return $authError;
        }

        // Calculate amount entirely server-side from child record
        $amount = $this->getRegistrationFees($child);
        $fees = $this->calculateServiceCharge($amount, $child->churches_id);

        try {
            // Create payment intent record
            $intent = $this->intentService->create([
                'churches_id' => $child->churches_id ?? 1,
                'child_id' => $child->id,
                'expected_amount' => $fees['total'],
                'currency' => 'EUR',
                'handling_fee' => $fees['service_charge'],
                'service_charge' => $fees['service_charge'],
                'gateway' => 'stripe',
                'metadata' => [
                    'email' => $request->email,
                    'parent_name' => $request->parent_name,
                    'payment_method' => $request->payment_method,
                    'base_amount' => $fees['base_amount'],
                    'service_charge' => $fees['service_charge'],
                    'total' => $fees['total'],
                ],
            ]);

            // Create Stripe PaymentIntent
            $amountInCents = (int) round($fees['total'] * 100);
            $childName = $child->child_name ?? 'Unknown';
            $childData = is_array($child->child_data) ? $child->child_data : [];
            $sacramentType = $child->sacrament_type
                ?: ($childData['sacrament_type'] ?? $childData['registration_type'] ?? 'Sacrament');

            $stripePaymentMethodTypes = $request->payment_method === 'direct_debit'
                ? ['sepa_debit']
                : ['card'];

            $paymentIntent = StripePaymentIntent::create([
                'amount' => $amountInCents,
                'currency' => 'eur',
                'payment_method_types' => $stripePaymentMethodTypes,
                'receipt_email' => $request->email,
                'description' => "Voluntary Contribution - {$sacramentType} ({$childName})",
                'metadata' => [
                    'payment_intent_reference' => $intent->unique_reference,
                    'child_id' => $child->id,
                    'churches_id' => $child->churches_id ?? 1,
                    'parent_name' => $request->parent_name,
                    'child_name' => $childName,
                    'sacrament_type' => $sacramentType,
                    'amount' => $fees['total'],
                    'base_amount' => $fees['base_amount'],
                    'service_charge' => $fees['service_charge'],
                    'payment_method' => $request->payment_method,
                ],
            ], ['idempotency_key' => $intent->unique_reference]);

            // Mark intent as pending with gateway transaction ID
            $this->intentService->markPendingWithGatewayId($intent, $paymentIntent->id);

            return response()->json([
                'success' => true,
                'client_secret' => $paymentIntent->client_secret,
                'payment_reference' => $intent->unique_reference,
                'amount' => $fees['total'],
                'base_amount' => $fees['base_amount'],
                'service_charge' => $fees['service_charge'],
                'handling_fee' => $fees['service_charge'],
            ]);
        } catch (ApiErrorException $e) {
            $this->cleanupFailedIntent($intent ?? null, $e->getMessage());

            Log::error('Failed to create Stripe PaymentIntent', [
                'child_id' => $request->child_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create payment session. Please try again.',
            ], 500);
        } catch (\Exception $e) {
            $this->cleanupFailedIntent($intent ?? null, $e->getMessage());

            Log::error('Failed to create PaymentIntent', [
                'child_id' => $request->child_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create payment session. Please try again.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/public/payment/success
     *
     * Redirect to frontend success page. Payment is confirmed via webhook only.
     */
    public function handleSuccess(Request $request)
    {
        $reference = $request->query('ref');
        $sessionId = $request->query('session_id');

        if ($request->acceptsHtml() && ! $request->expectsJson()) {
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');

            return redirect("{$frontendUrl}/contribution/success?ref={$reference}&session_id={$sessionId}");
        }

        return response()->json([
            'success' => true,
            'reference' => $reference,
            'message' => 'Payment processing. Confirmation will be sent via webhook.',
        ]);
    }

    /**
     * GET /api/v1/public/payment/cancel
     */
    public function handleCancel(Request $request)
    {
        $reference = $request->query('ref');

        if ($request->acceptsHtml() && ! $request->expectsJson()) {
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');

            return redirect("{$frontendUrl}/contribution/cancel?ref={$reference}");
        }

        return response()->json([
            'success' => true,
            'message' => 'Payment was cancelled.',
            'reference' => $reference,
        ]);
    }

    /**
     * POST /api/v1/public/payment/webhook
     *
     * Handle payment webhook events (Stripe or AIB). Authoritative source of payment confirmation.
     * Returns 5xx for retriable errors (DB, connection) so the gateway retries.
     * Returns 200 only for successful processing or non-recoverable business errors.
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        try {
            $gatewayName = $this->detectGatewayFromRequest($request);
            $gateway = $this->gatewayManager->driver($gatewayName);

            if (! $gateway->verifyCallback($request)) {
                return response()->json(['error' => 'Invalid signature'], 400);
            }

            $result = $gateway->normalizeCallback($request);

            if (! $result) {
                Log::warning("Failed to normalize {$gatewayName} webhook payload");

                return response()->json(['error' => 'Invalid payload'], 400);
            }

            // Extract intent reference from metadata / payload
            $intentReference = null;
            if ($gatewayName === 'stripe') {
                $payload = json_decode($request->getContent(), true);
                $metadata = $payload['data']['object']['metadata'] ?? [];
                $intentReference = $metadata['payment_intent_reference'] ?? null;
            } else {
                $intentReference = $request->input('oid') ?? $request->input('custom_ref_string');
            }

            Log::info("{$gatewayName} webhook processed", [
                'gateway' => $gatewayName,
                'status' => $result->status,
                'reference' => $intentReference,
                'gateway_txn_id' => $result->gatewayTransactionId,
            ]);

            $finalResult = $this->finalizationService->finalize($result, $intentReference);

            Log::info('Payment finalization result', [
                'reference' => $intentReference,
                'status' => $finalResult->status,
                'receipt_id' => $finalResult->receipt?->id,
            ]);

            return response()->json(['received' => true]);
        } catch (QueryException $e) {
            // Retriable — gateway will retry
            Log::error('Payment webhook DB error (will retry)', [
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'database_error'], 500);
        } catch (ConnectionException $e) {
            // Retriable — gateway will retry
            Log::error('Payment webhook connection error (will retry)', [
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'connection_error'], 500);
        } catch (\Exception $e) {
            // Non-retriable business logic error — return 200 to prevent infinite retries
            // but log prominently for manual investigation
            Log::critical('Payment webhook business logic error (manual investigation required)', [
                'error' => $e->getMessage(),
            ]);

            return response()->json(['received' => true, 'warning' => 'business_logic_error'], 200);
        }
    }

    /**
     * POST /api/v1/public/payment/aib/notification
     *
     * Handle AIB / Authipay server-to-server transaction notification webhook.
     */
    public function handleAibNotification(Request $request): JsonResponse
    {
        try {
            $gateway = $this->gatewayManager->driver('aib');

            if (! $gateway->verifyCallback($request)) {
                Log::warning('Invalid AIB notification signature');

                return response()->json(['error' => 'Invalid signature'], 400);
            }

            $result = $gateway->normalizeCallback($request);
            if (! $result) {
                return response()->json(['error' => 'Invalid payload'], 400);
            }

            $intentReference = $request->input('oid') ?? $request->input('custom_ref_string');
            $this->finalizationService->finalize($result, $intentReference);

            return response()->json(['received' => true, 'status' => 'OK']);
        } catch (QueryException $e) {
            Log::error('AIB notification DB error (will retry)', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'database_error'], 500);
        } catch (ConnectionException $e) {
            Log::error('AIB notification connection error (will retry)', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'connection_error'], 500);
        } catch (\Exception $e) {
            Log::critical('AIB notification business logic error', ['error' => $e->getMessage()]);

            return response()->json(['received' => true, 'warning' => 'business_logic_error'], 200);
        }
    }

    /**
     * POST/GET /api/v1/public/payment/aib/callback
     *
     * Handle AIB user browser redirect callback (responseSuccessURL / responseFailURL).
     */
    public function handleAibCallback(Request $request)
    {
        $gateway = $this->gatewayManager->driver('aib');
        $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/');

        $intentReference = $request->input('oid') ?? $request->input('custom_ref_string');
        $safeIntentReference = urlencode((string) ($intentReference ?? ''));

        if (! $gateway->verifyCallback($request)) {
            Log::warning('AIB browser callback invalid signature', ['oid' => $intentReference]);

            return redirect("{$frontendUrl}/contribution/cancel?ref={$safeIntentReference}&error=invalid_signature");
        }

        $result = $gateway->normalizeCallback($request);
        if (! $result) {
            return redirect("{$frontendUrl}/contribution/cancel?ref={$safeIntentReference}&error=invalid_payload");
        }

        $this->finalizationService->finalize($result, $intentReference);

        if ($result->isSuccessful()) {
            return redirect("{$frontendUrl}/contribution/success?ref={$safeIntentReference}&gateway=aib");
        }

        $errorMsg = urlencode($result->errorMessage ?? 'Payment was not approved');

        return redirect("{$frontendUrl}/contribution/cancel?ref={$safeIntentReference}&error={$errorMsg}&gateway=aib");
    }

    /**
     * Detect whether the incoming webhook/callback originated from Stripe or AIB.
     */
    protected function detectGatewayFromRequest(Request $request): string
    {
        if ($request->hasHeader('Stripe-Signature')) {
            return 'stripe';
        }

        if ($request->has('response_hash') || $request->has('hashExtended') || $request->has('approval_code') || $request->has('ipgTransactionId')) {
            return 'aib';
        }

        if ($request->has('gateway')) {
            return (string) $request->input('gateway');
        }

        return $this->gatewayManager->getDefaultDriver();
    }

    /**
     * POST /api/v1/public/payment/status
     *
     * Check payment status by intent reference.
     */
    public function getPaymentStatus(Request $request): JsonResponse
    {
        $request->validate([
            'reference' => 'required|string',
        ]);

        $intent = $this->intentService->findByReference($request->reference);

        if (! $intent) {
            return response()->json([
                'success' => false,
                'message' => 'Payment intent not found.',
            ], 404);
        }

        // If webhook hasn't finalized a pending Stripe payment yet, verify directly with Stripe
        if ($intent->status !== 'completed' && $intent->gateway === 'stripe' && ! empty($intent->gateway_transaction_id)) {
            try {
                $txnId = (string) $intent->gateway_transaction_id;
                $result = null;

                if (str_starts_with($txnId, 'pi_')) {
                    \Stripe\Stripe::setApiKey(config('services.stripe.secret_key') ?: config('services.stripe.secret'));
                    $stripePi = StripePaymentIntent::retrieve($txnId);
                    if (($stripePi->status ?? '') === 'succeeded') {
                        $amount = ($stripePi->amount_received ?? $stripePi->amount ?? 0) / 100;
                        $currency = strtoupper($stripePi->currency ?? 'eur');
                        $result = PaymentResult::approved($stripePi->id, $amount, $currency, [
                            'type' => 'payment_intent.succeeded',
                            'status' => $stripePi->status,
                            'metadata' => method_exists($stripePi->metadata, 'toArray')
                                ? $stripePi->metadata->toArray()
                                : (array) ($stripePi->metadata ?? []),
                        ]);
                    }
                } elseif (str_starts_with($txnId, 'cs_')) {
                    $queried = $this->gatewayManager->driver('stripe')->queryPayment($txnId);
                    if ($queried && $queried->status === 'approved') {
                        $result = $queried;
                    }
                }

                if ($result) {
                    $this->finalizationService->finalize($result, $intent->unique_reference);
                    $intent->refresh();
                }
            } catch (\Throwable $e) {
                Log::warning('Stripe status verification in getPaymentStatus failed', [
                    'reference' => $intent->unique_reference,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $receipt = Receipt::where('payment_intent_id', $intent->id)
            ->where('status', 'completed')
            ->first();

        return response()->json([
            'success' => true,
            'status' => $intent->status,
            'has_paid' => $intent->status === 'completed',
            'already_paid' => $intent->status === 'completed',
            'receipt' => $receipt ? [
                'amount' => $receipt->base_amount ?: $receipt->amount,
                'paid_at' => $receipt->paid_at,
                'reference' => $receipt->gateway_reference,
            ] : null,
        ]);
    }

    /**
     * Authorize public payment initiation for a child using a scoped payment_token
     * and/or the registered parent email address.
     */
    protected function authorizePaymentChild(Request $request, Child $child): ?JsonResponse
    {
        $paymentToken = $request->input('payment_token') ?? $request->input('token');
        $hasValidToken = false;

        if ($paymentToken) {
            $tokenData = $this->linkService->decryptToken((string) $paymentToken);
            if (! $tokenData
                || (int) ($tokenData['child_id'] ?? 0) !== (int) $child->id
                || (! empty($tokenData['churches_id']) && ! empty($child->churches_id) && (int) $tokenData['churches_id'] !== (int) $child->churches_id)) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Invalid or expired payment link.'),
                ], 403);
            }
            $hasValidToken = true;
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $registeredEmail = $childData['email_address']
            ?? $childData['email']
            ?? $childData['parent_email']
            ?? $childData['email_id']
            ?? null;

        if ($registeredEmail) {
            if (strtolower((string) $request->email) !== strtolower((string) $registeredEmail)) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Email does not match the registered email for this child.'),
                ], 422);
            }
        } elseif (! $hasValidToken) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __('Valid payment token is required.'),
            ], 403);
        }

        return null;
    }
}
