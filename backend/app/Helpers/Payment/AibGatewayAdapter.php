<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentIntent;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * AIB / Authipay (ABIMS) Payment Gateway Driver.
 *
 * Implements First Data / AIB Merchant Services IPG Connect hosted checkout,
 * HMAC-SHA256 extended hash generation, and callback verification.
 */
class AibGatewayAdapter implements PaymentGatewayInterface
{
    protected string $storeId;
    protected string $storeSecret;
    protected string $mode;
    protected string $connectEndpoint;
    protected string $currencyCode;
    protected string $timezone;
    protected string $language;

    public function __construct(?array $config = null)
    {
        $this->storeId = $config['store_id'] ?? (string) config('services.aib.store_id', '');
        $this->storeSecret = $config['store_secret'] ?? (string) config('services.aib.store_secret', '');
        $this->mode = strtolower($config['mode'] ?? (string) config('services.aib.mode', 'test'));
        $this->currencyCode = $config['currency_code'] ?? (string) config('services.aib.currency_code', '978');
        $this->timezone = $config['timezone'] ?? (string) config('services.aib.timezone', 'Europe/Dublin');
        $this->language = $config['language'] ?? (string) config('services.aib.language', 'en_IE');

        $this->connectEndpoint = $this->mode === 'live'
            ? 'https://www.ipg-online.com/connect/gateway/processing'
            : 'https://test.ipg-online.com/connect/gateway/processing';
    }

    public function getName(): string
    {
        return 'aib';
    }

    public function getConnectEndpoint(): string
    {
        return $this->connectEndpoint;
    }

    public function getStoreId(): string
    {
        return $this->storeId;
    }

    /**
     * Create an AIB / Authipay hosted payment form payload.
     */
    public function createPayment(PaymentIntent $intent, array $context): array
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/');
        $appUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        $amount = number_format((float) $intent->expected_amount, 2, '.', '');
        $datetime = now()->setTimezone(new DateTimeZone($this->timezone))->format('Y:m:d-H:i:s');

        $successUrl = $context['success_url']
            ?? "{$appUrl}/api/v1/public/payment/aib/callback";
        $failUrl = $context['cancel_url']
            ?? $context['fail_url']
            ?? "{$appUrl}/api/v1/public/payment/aib/callback";
        $notificationUrl = $context['notification_url']
            ?? "{$appUrl}/api/v1/public/payment/aib/notification";

        $fields = [
            'authenticateTransaction' => 'true',
            'txntype' => 'sale',
            'txndatetime' => $datetime,
            'hash_algorithm' => 'HMACSHA256',
            'checkoutoption' => 'combinedpage',
            'chargetotal' => $amount,
            'storename' => $this->storeId,
            'currency' => $this->currencyCode,
            'timezone' => $this->timezone,
            'responseSuccessURL' => $successUrl,
            'responseFailURL' => $failUrl,
            'transactionNotificationURL' => $notificationUrl,
            'oid' => $intent->unique_reference,
            'custom_ref_string' => $intent->unique_reference,
        ];

        if (! empty($this->language)) {
            $fields['language'] = $this->language;
        }

        if (! empty($context['is_mobile'])) {
            $fields['mobileMode'] = 'true';
        }

        // Generate extended HMAC-SHA256 hash across sorted parameters
        $hashExtended = $this->generateExtendedHash($fields);
        $fields['hashExtended'] = $hashExtended;

        // Generate auto-submitting form HTML for seamless POST redirect
        $formHtml = '<form id="aib_payment_form" method="post" action="' . htmlspecialchars($this->connectEndpoint, ENT_QUOTES, 'UTF-8') . '">';
        foreach ($fields as $key => $val) {
            $formHtml .= '<input type="hidden" name="' . htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8') . '"/>';
        }
        $formHtml .= '<input type="submit" id="submit" value="Pay Now" style="display: none;" /></form>';

        return [
            'session_id' => $intent->unique_reference,
            'url' => $this->connectEndpoint,
            'gateway_transaction_id' => $intent->unique_reference,
            'form_data' => $fields,
            'page_html' => $formHtml,
        ];
    }

    /**
     * Verify authenticity of AIB / Authipay callback or webhook.
     */
    public function verifyCallback(Request $request): bool
    {
        $params = $request->all();
        $responseHash = $params['response_hash'] ?? $params['hashExtended'] ?? $params['hash_extended'] ?? null;

        if (! $responseHash) {
            Log::warning('AIB callback received without response_hash');

            return false;
        }

        if (empty($this->storeSecret)) {
            Log::warning('AIB store secret not configured; unable to verify callback');

            return false;
        }

        // 1. Extended hash check: sort all incoming keys (excluding hash keys) and HMAC-SHA256
        $calculatedExtended = $this->generateExtendedHash($params);
        if (hash_equals($calculatedExtended, (string) $responseHash)) {
            return true;
        }

        // 2. Classic IPG hash fallback: approval_code + chargetotal + currency + txndatetime + storename
        $classicString = ($params['approval_code'] ?? '')
            . ($params['chargetotal'] ?? '')
            . ($params['currency'] ?? '')
            . ($params['txndatetime'] ?? '')
            . ($this->storeId ?: ($params['storename'] ?? ''));
        $calculatedClassic = base64_encode(hash_hmac('sha256', $classicString, $this->storeSecret, true));

        if (hash_equals($calculatedClassic, (string) $responseHash)) {
            return true;
        }

        Log::error('AIB callback signature verification failed', [
            'oid' => $params['oid'] ?? null,
            'ipgTransactionId' => $params['ipgTransactionId'] ?? null,
        ]);

        return false;
    }

    /**
     * Normalize AIB callback request into standard PaymentResult.
     */
    public function normalizeCallback(Request $request): ?PaymentResult
    {
        $data = $request->all();

        if (empty($data)) {
            Log::error('AIB callback payload is empty');

            return null;
        }

        $status = strtoupper((string) ($data['status'] ?? ''));
        $gatewayTxnId = (string) ($data['ipgTransactionId']
            ?? $data['endpointTransactionId']
            ?? $data['refnumber']
            ?? $data['oid']
            ?? 'unknown');
        $amount = (float) ($data['chargetotal'] ?? 0);

        // Normalize currency (ISO numeric 978 => EUR, etc.)
        $currencyRaw = (string) ($data['currency'] ?? '978');
        $currency = match ($currencyRaw) {
            '978', 'EUR', 'eur' => 'EUR',
            '826', 'GBP', 'gbp' => 'GBP',
            '840', 'USD', 'usd' => 'USD',
            default => strtoupper($currencyRaw),
        };

        $raw = $data;

        if ($status === 'APPROVED') {
            return PaymentResult::approved($gatewayTxnId, $amount, $currency, $raw);
        }

        if ($status === 'WAITING') {
            return PaymentResult::waiting($gatewayTxnId, $amount, $currency, $raw);
        }

        if ($status === 'DECLINED' || $status === 'FAILED') {
            $errorCode = (string) ($data['fail_rc'] ?? $data['processor_response_code'] ?? 'gateway_declined');
            $errorMessage = (string) ($data['fail_reason'] ?? $data['approval_code'] ?? 'Payment was declined.');

            return PaymentResult::failed(
                $gatewayTxnId,
                $amount,
                $currency,
                $errorCode,
                $errorMessage,
                $raw
            );
        }

        Log::info('Unhandled AIB payment status', [
            'status' => $status,
            'oid' => $data['oid'] ?? null,
        ]);

        return PaymentResult::waiting($gatewayTxnId, $amount, $currency, $raw);
    }

    /**
     * Direct transaction query.
     */
    public function queryPayment(string $transactionId): ?PaymentResult
    {
        // ponytail: AIB/Authipay IPG Connect is primarily an asynchronous callback / hosted checkout flow.
        // Synchronous order inquiry requires First Data Web Services SOAP/REST API credentials.
        // Returns null to defer to async callback notifications until parish requests direct inquiry API.
        Log::info('AIB direct queryPayment called (async callback flow active)', ['transaction_id' => $transactionId]);

        return null;
    }

    /**
     * Calculate HMAC-SHA256 extended hash across sorted parameters.
     * Matches AIBPaymentClass::generateExtendedHash in D:/Acumen/church_michael.
     */
    public function generateExtendedHash(array $fields, ?string $secret = null): string
    {
        $secret = $secret ?? $this->storeSecret;
        $copy = $fields;
        unset($copy['hashExtended'], $copy['response_hash'], $copy['hash_extended']);
        ksort($copy);

        $stringToHash = implode('|', $copy);

        return base64_encode(hash_hmac('sha256', $stringToHash, $secret, true));
    }
}

