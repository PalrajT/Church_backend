<?php

namespace Tests\Unit;

use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Services\Child\ReceiptService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

class ReceiptMethodNormalizationTest extends TestCase
{
    private bool $bootstrapped = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        $this->bootstrapped = true;
    }

    protected function tearDown(): void
    {
        if ($this->bootstrapped) {
            restore_error_handler();
            restore_exception_handler();
        }
        parent::tearDown();
    }

    public function test_store_normalizes_payment_method_into_history_buckets(): void
    {
        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_name' => 'Method Norm Child',
            'email' => 'method-norm-'.uniqid().'@example.com',
            'status' => 'APPROVED',
        ]);

        $svc = new ReceiptService;

        $manual = $svc->store((object) [
            'id' => null,
            'user' => null,
            'child_id' => $child->id,
            'email' => null,
            'amount' => 10.0,
            'payment_type' => null,
            'payment_method' => null,
            'payment_gateway' => null,
            'status' => null,
            'notes' => 'cash at office',
            'comments' => null,
        ]);

        $this->assertNotNull($manual, 'manual receipt must be stored');
        $this->assertSame('manual', $manual->payment_method);

        $waiver = $svc->store((object) [
            'id' => null,
            'user' => null,
            'child_id' => $child->id,
            'email' => null,
            'amount' => 10.0,
            'payment_type' => 'fee_waiver',
            'payment_method' => 'Fee Waiver',
            'payment_gateway' => null,
            'status' => null,
            'notes' => 'scholarship reason',
            'comments' => null,
        ]);

        $this->assertNotNull($waiver, 'fee waiver receipt must be stored');
        $this->assertSame('fee waiver', $waiver->payment_method);

        Receipt::whereIn('id', [$manual->id, $waiver->id])->get()->each->delete();
        $child->delete();
    }
}
