<?php

namespace Tests\Unit;

use App\Models\Child\Child;
use App\Models\Payment\PaymentIntent;
use App\Services\Payment\AibGatewayAdapter;
use App\Services\Payment\PaymentFinalizationService;
use App\Services\Payment\PaymentGatewayInterface;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentIntentService;
use App\Services\Payment\PaymentResult;
use App\Services\Payment\StripeGatewayAdapter;
use Illuminate\Http\Request;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        BaseTestCase::setUp();
    }

    public function test_gateways_implement_payment_gateway_interface(): void
    {
        $stripe = new StripeGatewayAdapter;
        $aib = new AibGatewayAdapter([
            'store_id' => '123456',
            'store_secret' => 'test_secret',
            'mode' => 'test',
        ]);

        $this->assertInstanceOf(PaymentGatewayInterface::class, $stripe);
        $this->assertInstanceOf(PaymentGatewayInterface::class, $aib);
        $this->assertEquals('stripe', $stripe->getName());
        $this->assertEquals('aib', $aib->getName());
    }

    public function test_manager_resolves_default_and_explicit_drivers(): void
    {
        $manager = new PaymentGatewayManager($this->app);

        $defaultDriver = $manager->driver();
        $this->assertInstanceOf(StripeGatewayAdapter::class, $defaultDriver);
        $this->assertEquals('stripe', $defaultDriver->getName());

        $aibDriver = $manager->driver('aib');
        $this->assertInstanceOf(AibGatewayAdapter::class, $aibDriver);
        $this->assertEquals('aib', $aibDriver->getName());

        $authipayDriver = $manager->driver('authipay');
        $this->assertInstanceOf(AibGatewayAdapter::class, $authipayDriver);

        $abimsDriver = $manager->driver('abims');
        $this->assertInstanceOf(AibGatewayAdapter::class, $abimsDriver);
    }

    public function test_manager_throws_on_unsupported_driver(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported payment gateway driver: [paypal]');

        $manager = new PaymentGatewayManager($this->app);
        $manager->driver('paypal');
    }

    public function test_aib_create_payment_generates_correct_payload_and_hash(): void
    {
        $secret = 'test_shared_secret_xyz';
        $storeId = '99770023';

        $aib = new AibGatewayAdapter([
            'store_id' => $storeId,
            'store_secret' => $secret,
            'mode' => 'test',
            'currency_code' => '978',
            'timezone' => 'Europe/Dublin',
            'language' => 'en_IE',
        ]);

        $this->assertEquals('https://test.ipg-online.com/connect/gateway/processing', $aib->getConnectEndpoint());

        $intent = new PaymentIntent;
        $intent->unique_reference = 'intent-uuid-12345';
        $intent->expected_amount = '101.50';
        $intent->currency = 'EUR';
        $intent->churches_id = 1;

        $result = $aib->createPayment($intent, [
            'email' => 'parent@example.com',
            'parent_name' => 'Mary Doe',
            'payment_method' => 'card',
        ]);

        $this->assertEquals('intent-uuid-12345', $result['session_id']);
        $this->assertEquals('https://test.ipg-online.com/connect/gateway/processing', $result['url']);
        $this->assertEquals('intent-uuid-12345', $result['gateway_transaction_id']);

        $formData = $result['form_data'];
        $this->assertEquals('true', $formData['authenticateTransaction']);
        $this->assertEquals('sale', $formData['txntype']);
        $this->assertEquals('HMACSHA256', $formData['hash_algorithm']);
        $this->assertEquals('combinedpage', $formData['checkoutoption']);
        $this->assertEquals('101.50', $formData['chargetotal']);
        $this->assertEquals($storeId, $formData['storename']);
        $this->assertEquals('978', $formData['currency']);
        $this->assertEquals('Europe/Dublin', $formData['timezone']);
        $this->assertEquals('en_IE', $formData['language']);
        $this->assertEquals('intent-uuid-12345', $formData['oid']);
        $this->assertEquals('intent-uuid-12345', $formData['custom_ref_string']);
        $this->assertNotEmpty($formData['hashExtended']);

        // Verify hashExtended can be independently verified
        $copy = $formData;
        unset($copy['hashExtended']);
        ksort($copy);
        $expectedHash = base64_encode(hash_hmac('sha256', implode('|', $copy), $secret, true));
        $this->assertEquals($expectedHash, $formData['hashExtended']);

        // Check HTML form output
        $this->assertStringContainsString('action="https://test.ipg-online.com/connect/gateway/processing"', $result['page_html']);
        $this->assertStringContainsString('name="oid" value="intent-uuid-12345"', $result['page_html']);
        $this->assertStringContainsString('name="chargetotal" value="101.50"', $result['page_html']);
    }

    public function test_aib_live_mode_uses_production_endpoint(): void
    {
        $aib = new AibGatewayAdapter([
            'store_id' => '123',
            'store_secret' => 'sec',
            'mode' => 'live',
        ]);

        $this->assertEquals('https://www.ipg-online.com/connect/gateway/processing', $aib->getConnectEndpoint());
    }

    public function test_aib_verify_callback_with_extended_hash(): void
    {
        $secret = 'super_secret_key';
        $aib = new AibGatewayAdapter([
            'store_id' => 'store123',
            'store_secret' => $secret,
        ]);

        $params = [
            'oid' => 'order-abc-123',
            'status' => 'APPROVED',
            'chargetotal' => '50.00',
            'currency' => '978',
            'txndatetime' => '2026:11:10-12:00:00',
            'ipgTransactionId' => '84607935760',
            'approval_code' => 'Y:353476:4607935760',
        ];

        // Compute valid extended hash
        $params['response_hash'] = $aib->generateExtendedHash($params, $secret);

        $request = Request::create('/api/public/payment/aib/notification', 'POST', $params);
        $this->assertTrue($aib->verifyCallback($request));

        // Tamper with amount
        $tampered = $params;
        $tampered['chargetotal'] = '10.00';
        $tamperedRequest = Request::create('/api/public/payment/aib/notification', 'POST', $tampered);
        $this->assertFalse($aib->verifyCallback($tamperedRequest));
    }

    public function test_aib_verify_callback_with_classic_ipg_hash(): void
    {
        $secret = 'super_secret_key';
        $storeId = 'store123';
        $aib = new AibGatewayAdapter([
            'store_id' => $storeId,
            'store_secret' => $secret,
        ]);

        $approvalCode = 'Y:353476:4607935760';
        $chargeTotal = '75.00';
        $currency = '978';
        $txndatetime = '2026:11:10-12:00:00';

        // Classic hash: approval_code . chargetotal . currency . txndatetime . storename
        $classicString = $approvalCode . $chargeTotal . $currency . $txndatetime . $storeId;
        $classicHash = base64_encode(hash_hmac('sha256', $classicString, $secret, true));

        $params = [
            'oid' => 'order-classic',
            'approval_code' => $approvalCode,
            'chargetotal' => $chargeTotal,
            'currency' => $currency,
            'txndatetime' => $txndatetime,
            'storename' => $storeId,
            'status' => 'APPROVED',
            'response_hash' => $classicHash,
        ];

        $request = Request::create('/api/public/payment/aib/notification', 'POST', $params);
        $this->assertTrue($aib->verifyCallback($request));
    }

    public function test_aib_verify_callback_fails_when_hash_or_secret_missing(): void
    {
        $aibWithoutSecret = new AibGatewayAdapter([
            'store_id' => 'store123',
            'store_secret' => '',
        ]);

        $requestWithHash = Request::create('/webhook', 'POST', ['response_hash' => 'some_hash']);
        $this->assertFalse($aibWithoutSecret->verifyCallback($requestWithHash));

        $aibWithSecret = new AibGatewayAdapter([
            'store_id' => 'store123',
            'store_secret' => 'sec',
        ]);
        $requestWithoutHash = Request::create('/webhook', 'POST', ['oid' => '123']);
        $this->assertFalse($aibWithSecret->verifyCallback($requestWithoutHash));
    }

    public function test_aib_normalize_callback_approved(): void
    {
        $aib = new AibGatewayAdapter;

        $params = [
            'oid' => 'test-oid-99',
            'status' => 'APPROVED',
            'chargetotal' => '85.50',
            'currency' => '978',
            'ipgTransactionId' => 'IPG-TXN-888',
            'approval_code' => 'Y:123456',
        ];

        $request = Request::create('/callback', 'POST', $params);
        $result = $aib->normalizeCallback($request);

        $this->assertNotNull($result);
        $this->assertTrue($result->isSuccessful());
        $this->assertFalse($result->isFailed());
        $this->assertEquals('approved', $result->status);
        $this->assertEquals(85.50, $result->amount);
        $this->assertEquals('EUR', $result->currency);
        $this->assertEquals('IPG-TXN-888', $result->gatewayTransactionId);
    }

    public function test_aib_normalize_callback_declined_or_failed(): void
    {
        $aib = new AibGatewayAdapter;

        $params = [
            'oid' => 'test-oid-declined',
            'status' => 'DECLINED',
            'chargetotal' => '120.00',
            'currency' => 'EUR',
            'ipgTransactionId' => 'IPG-FAIL-1',
            'fail_rc' => '50716',
            'fail_reason' => '3D Secure authentication failed',
        ];

        $request = Request::create('/callback', 'POST', $params);
        $result = $aib->normalizeCallback($request);

        $this->assertNotNull($result);
        $this->assertFalse($result->isSuccessful());
        $this->assertTrue($result->isFailed());
        $this->assertEquals('failed', $result->status);
        $this->assertEquals('50716', $result->errorCode);
        $this->assertEquals('3D Secure authentication failed', $result->errorMessage);
    }

    public function test_aib_normalize_callback_waiting(): void
    {
        $aib = new AibGatewayAdapter;

        $params = [
            'oid' => 'test-oid-wait',
            'status' => 'WAITING',
            'chargetotal' => '40.00',
            'currency' => '978',
            'ipgTransactionId' => 'IPG-WAIT-1',
        ];

        $request = Request::create('/callback', 'POST', $params);
        $result = $aib->normalizeCallback($request);

        $this->assertNotNull($result);
        $this->assertTrue($result->isWaiting());
        $this->assertEquals('waiting', $result->status);
    }

    public function test_aib_query_payment_returns_null_and_logs(): void
    {
        $aib = new AibGatewayAdapter;
        $this->assertNull($aib->queryPayment('tx_123'));
    }

    public function test_manager_resolves_gateway_for_intent(): void
    {
        $manager = new PaymentGatewayManager($this->app);

        $stripeIntent = new PaymentIntent;
        $stripeIntent->gateway = 'stripe';
        $this->assertInstanceOf(StripeGatewayAdapter::class, $manager->getGatewayForIntent($stripeIntent));

        $aibIntent = new PaymentIntent;
        $aibIntent->gateway = 'aib';
        $this->assertInstanceOf(AibGatewayAdapter::class, $manager->getGatewayForIntent($aibIntent));

        $abimsIntent = new PaymentIntent;
        $abimsIntent->gateway = 'abims';
        $this->assertInstanceOf(AibGatewayAdapter::class, $manager->getGatewayForIntent($abimsIntent));
    }

    public function test_payment_controller_get_publishable_key_returns_gateway_info(): void
    {
        config(['services.aib.store_id' => 'parish_store_123', 'services.aib.mode' => 'test']);

        $manager = $this->createMock(PaymentGatewayManager::class);
        $aib = new AibGatewayAdapter(['store_id' => 'parish_store_123', 'mode' => 'test']);
        $manager->method('getGatewayForChurch')->willReturn($aib);

        $controller = new \App\Http\Controllers\Public\PaymentController(
            $this->createMock(StripeGatewayAdapter::class),
            $this->createMock(PaymentIntentService::class),
            $this->createMock(PaymentFinalizationService::class),
            $this->createMock(\App\Services\Payment\PaymentLinkService::class),
            $manager
        );

        $request = Request::create('/config', 'POST', ['churches_id' => 99]);
        $response = $controller->getPublishableKey($request);
        $data = $response->getData(true);

        $this->assertTrue($data['success']);
        $this->assertEquals('aib', $data['gateway']);
        $this->assertEquals('parish_store_123', $data['store_id']);
        $this->assertEquals('test', $data['mode']);
    }
}
