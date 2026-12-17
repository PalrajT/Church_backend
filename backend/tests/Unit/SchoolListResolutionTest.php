<?php

namespace Tests\Unit;

use App\Http\Controllers\Public\PaymentController;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\Settings\SchoolList;
use App\Services\Payment\PaymentFinalizationService;
use App\Services\Payment\PaymentIntentService;
use App\Services\Payment\PaymentLinkService;
use App\Services\Payment\StripeGatewayAdapter;
use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\TestCase;

class SchoolListResolutionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        restore_exception_handler();
        parent::tearDown();
    }

    public function test_resolves_school_with_curly_and_straight_apostrophes(): void
    {
        // Holy Redeemer Parish (churches_id = 4)
        $holyRedeemerSchool = SchoolList::resolveSchool('St. Patricks School', 4);
        $this->assertNotNull($holyRedeemerSchool);
        $this->assertEquals(10, $holyRedeemerSchool->id);
        $this->assertEquals(40.0, (float) $holyRedeemerSchool->registration_fees);

        // Enniskerry (churches_id = 1)
        $enniskerrySchool = SchoolList::resolveSchool("St Patrick's", 1);
        $this->assertNotNull($enniskerrySchool);
        $this->assertEquals(6, $enniskerrySchool->id);
        $this->assertEquals(0.0, (float) $enniskerrySchool->registration_fees);

        // St. Peter's Parish (churches_id = 2)
        $stPetersSchool = SchoolList::resolveSchool('St. Peters School', 2);
        $this->assertNotNull($stPetersSchool);
        $this->assertEquals(11, $stPetersSchool->id);
        $this->assertEquals(30.0, (float) $stPetersSchool->registration_fees);
    }

    public function test_payment_balance_resolves_school_fee_when_not_in_child_data(): void
    {
        $controller = new PaymentController(
            $this->createMock(StripeGatewayAdapter::class),
            $this->createMock(PaymentIntentService::class),
            $this->createMock(PaymentFinalizationService::class),
            $this->createMock(PaymentLinkService::class)
        );

        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('calculateChildBalance');
        $method->setAccessible(true);

        // Child with Holy Redeemer and St. Patricks School, but no registration_fees in child_data
        $child = new Child;
        $child->churches_id = 4;
        $child->child_data = [
            'candidate_first_name' => 'John',
            'candidate_last_name' => 'Doe',
            'parish' => 'Holy Redeemer Parish',
            'church' => 'St. Patricks School',
            'school' => 'St. Patricks School',
        ];

        $balance = $method->invoke($controller, $child);

        // Must resolve to €40 from SchoolList, NOT the hardcoded €105 default!
        $this->assertEquals(40.0, $balance['invoice']);
        $this->assertEquals(40.0, $balance['balance']);
    }

    public function test_payment_summary_shows_overpayment_as_negative_balance(): void
    {
        $child = $this->childWithInvoice(30.0, [$this->receipt(110.0, 'payment')]);

        $summary = $child->paymentSummary();

        $this->assertEquals(30.0, $summary['invoice']);
        $this->assertEquals(110.0, $summary['paid']);
        $this->assertEquals(-80.0, $summary['balance']);
        $this->assertEquals(0.0, $summary['due']);
        $this->assertSame('paid', $summary['status']);
    }

    public function test_waiver_covering_invoice_counts_as_paid(): void
    {
        $child = $this->childWithInvoice(30.0, [$this->receipt(30.0, 'fee_waiver')]);

        $summary = $child->paymentSummary();

        $this->assertEquals(30.0, $summary['waived']);
        $this->assertEquals(0.0, $summary['balance']);
        $this->assertSame('paid', $summary['status']);
    }

    public function test_partial_payment_is_partial_and_balance_still_due(): void
    {
        $child = $this->childWithInvoice(100.0, [
            $this->receipt(40.0, 'payment'),
            $this->receipt(40.0, 'fee_waiver'),
        ]);

        $summary = $child->paymentSummary();

        $this->assertEquals(20.0, $summary['balance']);
        $this->assertEquals(20.0, $summary['due']);
        $this->assertSame('partial', $summary['status']);
    }

    public function test_receipts_predating_the_child_row_are_ignored(): void
    {
        // A re-created child (table wipe) inherits an id with old receipts attached.
        $child = $this->childWithInvoice(30.0, [
            $this->receipt(110.0, 'payment', 'completed', '2026-10-09 06:19:46'),
        ]);
        $child->created_at = '2026-10-09 06:58:47';

        $summary = $child->paymentSummary();

        $this->assertEquals(0.0, $summary['paid']);
        $this->assertEquals(30.0, $summary['balance']);
        $this->assertSame('not_paid', $summary['status']);
    }

    public function test_service_charge_is_excluded_from_the_main_payment(): void
    {
        // Online payment: invoice 50, charged 50 + 5 service charge → receipt amount 55.
        $child = $this->childWithInvoice(50.0, [
            $this->receipt(55.0, 'payment', 'completed', '2026-10-09 12:00:00', 50.0),
        ]);

        $summary = $child->paymentSummary();

        $this->assertEquals(50.0, $summary['paid']);
        $this->assertEquals(0.0, $summary['balance']);
        $this->assertEquals(0.0, $summary['due']);
        $this->assertSame('paid', $summary['status']);
    }

    private function childWithInvoice(float $invoice, array $receipts): Child
    {
        $child = new Child;
        $child->child_data = ['candidate_first_name' => 'Test', 'candidate_surname' => 'Child', 'invoice_amount' => $invoice];
        $child->setRelation('receipts', collect($receipts));

        return $child;
    }

    private function receipt(float $amount, string $type = 'payment', string $status = 'completed', string $createdAt = '2026-10-09 12:00:00', ?float $baseAmount = null): Receipt
    {
        $receipt = new Receipt;
        $receipt->amount = $amount;
        $receipt->base_amount = $baseAmount;
        $receipt->service_charge = $baseAmount !== null ? round($amount - $baseAmount, 2) : null;
        $receipt->payment_type = $type;
        $receipt->payment_method = $type === 'fee_waiver' ? 'Fee Waiver' : 'stripe';
        $receipt->status = $status;
        $receipt->created_at = $createdAt;

        return $receipt;
    }
}
