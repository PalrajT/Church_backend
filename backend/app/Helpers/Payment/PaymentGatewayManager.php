<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentIntent;
use App\Models\Settings\Configuration;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Payment Gateway Manager / Factory.
 * Resolves gateway drivers (Stripe as default, AIB/Authipay for parishes requiring domestic clearing).
 */
class PaymentGatewayManager
{
    /**
     * Cached instantiated drivers.
     *
     * @var array<string, PaymentGatewayInterface>
     */
    protected array $drivers = [];

    public function __construct(protected Application $app) {}

    /**
     * Get a gateway driver instance by name.
     */
    public function driver(?string $name = null): PaymentGatewayInterface
    {
        $name = strtolower(trim((string) ($name ?: $this->getDefaultDriver())));

        return $this->drivers[$name] ??= $this->resolve($name);
    }

    /**
     * Get the default driver name. Defaults to 'stripe'.
     */
    public function getDefaultDriver(): string
    {
        return config('services.payment.default_gateway', 'stripe');
    }

    /**
     * Resolve the gateway configured for a specific church / parish.
     * Falls back to default gateway ('stripe').
     */
    public function getGatewayForChurch(?int $churchId = null): PaymentGatewayInterface
    {
        if ($churchId) {
            $configuredGateway = $this->resolveChurchGatewayName($churchId);
            if ($configuredGateway) {
                return $this->driver($configuredGateway);
            }
        }

        return $this->driver();
    }

    /**
     * Resolve gateway appropriate for an existing PaymentIntent.
     */
    public function getGatewayForIntent(PaymentIntent $intent): PaymentGatewayInterface
    {
        if (! empty($intent->gateway)) {
            return $this->driver($intent->gateway);
        }

        return $this->getGatewayForChurch($intent->churches_id);
    }

    /**
     * Check database configuration for parish gateway override.
     */
    protected function resolveChurchGatewayName(int $churchId): ?string
    {
        try {
            $config = Configuration::withoutGlobalScopes()
                ->where('churches_id', $churchId)
                ->where(function ($q) {
                    $q->where('type', 'payment_gateway')
                        ->orWhere('type', 'payment_provider')
                        ->orWhere('type', 'Payment Gateway');
                })
                ->first();

            if ($config) {
                $val = strtolower(trim((string) ($config->percentage_amount ?: $config->value)));
                if (in_array($val, ['stripe', 'aib', 'authipay', 'abims'], true)) {
                    return $val;
                }
            }
        } catch (\Throwable $e) {
            // ponytail: Graceful fallback if database schema or tenant connection differs during setup
        }

        return null;
    }

    /**
     * Instantiate the requested driver.
     */
    protected function resolve(string $name): PaymentGatewayInterface
    {
        return match ($name) {
            'stripe' => $this->app->make(StripeGatewayAdapter::class),
            'aib', 'authipay', 'abims' => $this->app->make(AibGatewayAdapter::class),
            default => throw new InvalidArgumentException("Unsupported payment gateway driver: [{$name}]"),
        };
    }
}

