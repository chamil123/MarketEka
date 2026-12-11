<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Where to send the buyer to pay (K-6-03: a hosted checkout, so card details never reach us).
 * PayHere wants a form posted to its page; others a plain link.
 */
final readonly class GatewayCheckout
{
    /**
     * @param  'GET'|'POST'  $method
     * @param  array<string, string>  $fields  form fields to post, signed by the gateway's rules
     */
    public function __construct(
        public string $method,
        public string $url,
        public array $fields = [],
    ) {}
}
