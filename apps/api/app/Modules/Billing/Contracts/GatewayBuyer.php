<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Who pays, as a hosted checkout asks for it (K-6-03; PayHere requires a name, email, phone,
 * address and city). Only what the member gave Marketeka; card details never reach us.
 */
final readonly class GatewayBuyer
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $phone,
        public string $address,
        public string $city,
        public string $country = 'Sri Lanka',
    ) {}
}
