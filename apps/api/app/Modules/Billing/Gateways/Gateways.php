<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Contracts\Gateway;
use Illuminate\Contracts\Container\Container;

/**
 * The gateway in use (`billing.gateway`), when it is set up; null otherwise, and then only orders
 * that cost nothing complete (K-6-03).
 */
final readonly class Gateways
{
    public function __construct(private Container $app) {}

    public function current(): ?Gateway
    {
        return match (config('billing.gateway')) {
            PayHere::CODE => PayHere::configured() ? $this->app->make(PayHere::class) : null,
            default => null,
        };
    }

    /**
     * The gateway in use, if its code is this one (a callback's address names it). A bank transfer
     * (K-6-13) is always known, so a payment made that way can be refunded whatever is in use.
     */
    public function named(string $code): ?Gateway
    {
        if ($code === BankTransfer::CODE) {
            return $this->app->make(BankTransfer::class);
        }
        $gateway = $this->current();

        return $gateway !== null && $gateway->code() === $code ? $gateway : null;
    }
}
