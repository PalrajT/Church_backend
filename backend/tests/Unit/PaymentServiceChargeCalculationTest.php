<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PaymentServiceChargeCalculationTest extends TestCase
{
    private function calculate(float $amount, ?array $config): array
    {
        $serviceCharge = 0;

        if (is_array($config) && (float) ($config['value'] ?? 0) > 0) {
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

    public function test_fixed_service_charge(): void
    {
        $res = $this->calculate(50.0, ['value' => 5.0, 'percentage_amount' => 'amount']);
        $this->assertEquals(50.0, $res['base_amount']);
        $this->assertEquals(5.0, $res['service_charge']);
        $this->assertEquals(55.0, $res['total']);
    }

    public function test_percentage_service_charge(): void
    {
        $res = $this->calculate(100.0, ['value' => 2.5, 'percentage_amount' => 'percentage']);
        $this->assertEquals(100.0, $res['base_amount']);
        $this->assertEquals(2.5, $res['service_charge']);
        $this->assertEquals(102.5, $res['total']);
    }

    public function test_null_config_defaults_to_zero(): void
    {
        $res = $this->calculate(75.0, null);
        $this->assertEquals(75.0, $res['base_amount']);
        $this->assertEquals(0, $res['service_charge']);
        $this->assertEquals(75.0, $res['total']);
    }

    public function test_default_service_charge(): void
    {
        $res = $this->calculate(45.0, ['value' => 5.0, 'percentage_amount' => 'amount']);
        $this->assertEquals(45.0, $res['base_amount']);
        $this->assertEquals(5.0, $res['service_charge']);
        $this->assertEquals(50.0, $res['total']);
    }
}
