<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Gateways\Gateways;
use App\Shared\Http\ApiException;
use App\Shared\Monitoring\Alerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Where the payment gateway posts a payment's outcome (K-6-03; PayHere's `notify_url`). Public:
 * the gateway's signature is what is trusted, never the buyer's return to the site. A repeated
 * callback changes nothing. Not for the website.
 */
final readonly class GatewayNotifyController
{
    public function __construct(
        private Gateways $gateways,
        private RecordPayment $record,
        private Alerts $alerts,
    ) {}

    /**
     * Receives a payment's outcome from the gateway.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404: not the gateway in use), invalid_callback (400: the signature does not match)
     */
    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        $driver = $this->gateways->named($gateway) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        /** @var array<string, mixed> $payload */
        $payload = $request->post();
        $payment = $driver->verify($payload);
        if ($payment === null) {
            Log::warning('A payment callback failed its signature check', ['gateway' => $gateway, 'order' => is_scalar($payload['order_id'] ?? null) ? (string) $payload['order_id'] : null]);
            throw new ApiException('invalid_callback', 'billing::errors.invalid_callback', 400);
        }

        if ($payment->outcome === GatewayOutcome::Chargeback) {
            $this->alerts->raise('billing_chargeback', 'A payment was charged back: check it with the gateway', ['gateway' => $gateway, 'order' => $payment->orderPublicId, 'reference' => $payment->reference]);
        } elseif ($payment->outcome !== GatewayOutcome::Pending) {
            $this->record->record($driver->code(), $payment);
        }

        return response()->json(['data' => ['received' => true]]);
    }
}
