<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * A payment gateway (K-6-03; R13: PayHere first, behind this interface, LANKAQR through a second).
 * Which one is `billing.gateway`; with none set, orders that cost nothing still complete (a staff
 * grant, an offer, a free boost), and a paid order says payments are not open. A gateway only
 * moves money to Marketeka for its own products (BR14).
 */
interface Gateway
{
    /** Its name in `payments.gateway` ("payhere"). */
    public function code(): string;

    /** Starts paying an order on the gateway's own page: card details never reach us. */
    public function checkout(OrderData $order, GatewayBuyer $buyer, string $returnUrl, string $cancelUrl): GatewayCheckout;

    /**
     * Reads a callback: the payment it reports, or null when it is not the gateway's (its
     * signature does not match). Never trust the browser's return to the site: only this.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verify(array $payload): ?GatewayPayment;

    /**
     * The payments the gateway holds for an order, as its records show them (reconciliation,
     * K-6-04).
     *
     * @return list<GatewayPayment>
     *
     * @throws GatewayUnavailable
     */
    public function payments(string $orderPublicId): array;

    /**
     * Gives a payment back: in full when `$amountMinor` is null, else that part of it (K-6-11).
     *
     * @throws GatewayUnavailable
     */
    public function refund(string $reference, ?int $amountMinor, string $reason): GatewayRefund;
}
