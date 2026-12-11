<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Contracts\Gateway;
use App\Modules\Billing\Contracts\GatewayBuyer;
use App\Modules\Billing\Contracts\GatewayCheckout;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\GatewayRefund;
use App\Modules\Billing\Contracts\GatewayUnavailable;
use App\Modules\Billing\Contracts\OrderData;
use App\Shared\I18n\Text;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * PayHere (K-6-03, R13), from its developer documents [O] (support.payhere.lk, read 10 Dec 2026):
 *
 * - Checkout: a form posted to PayHere's page, signed with
 *   MD5(merchant_id . order_id . amount(2 decimals) . currency . MD5(secret)), upper case.
 * - Notify: PayHere posts the outcome to `notify_url` (public; it cannot reach localhost), signed
 *   with MD5(merchant_id . order_id . payhere_amount . payhere_currency . status_code . MD5(secret)).
 *   status_code: 2 paid, 0 pending, -1 cancelled, -2 failed, -3 charged back. The buyer's return to
 *   the site carries nothing to trust.
 * - Merchant API (an app id and secret, and the server's address on PayHere's list): an OAuth token
 *   (about 10 minutes), the payments of an order (reconciliation), and refunds.
 *
 * Settings: `billing.payhere`. The sandbox is used until `sandbox` is false.
 */
final readonly class PayHere implements Gateway
{
    public const string CODE = 'payhere';

    /** Card details PayHere adds to a callback: never kept (masked or not). */
    private const array CARD_FIELDS = ['card_holder_name', 'card_no', 'card_expiry', 'customer_token'];

    public static function configured(): bool
    {
        return (string) config('billing.payhere.merchant_id') !== '' && (string) config('billing.payhere.merchant_secret') !== '';
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function checkout(OrderData $order, GatewayBuyer $buyer, string $returnUrl, string $cancelUrl): GatewayCheckout
    {
        $amount = self::decimal($order->totalMinor);
        $items = implode(', ', array_map(static fn ($item): string => $item->productName, $order->items));

        return new GatewayCheckout('POST', $this->base().'/pay/checkout', [
            'merchant_id' => $this->merchantId(),
            'return_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
            'notify_url' => $this->notifyUrl(),
            'first_name' => $buyer->firstName,
            'last_name' => $buyer->lastName,
            'email' => $buyer->email,
            'phone' => $buyer->phone,
            'address' => $buyer->address,
            'city' => $buyer->city,
            'country' => $buyer->country,
            'order_id' => $order->publicId,
            'items' => Text::truncate($items === '' ? 'Marketeka' : $items, 100),
            'currency' => $order->currency,
            'amount' => $amount,
            'hash' => $this->checkoutHash($order->publicId, $amount, $order->currency),
        ]);
    }

    public function verify(array $payload): ?GatewayPayment
    {
        $merchant = self::field($payload, 'merchant_id');
        $orderId = self::field($payload, 'order_id');
        $amount = self::field($payload, 'payhere_amount');
        $currency = self::field($payload, 'payhere_currency');
        $status = self::field($payload, 'status_code');
        $signature = strtoupper(self::field($payload, 'md5sig'));
        if ($merchant === '' || $merchant !== $this->merchantId() || $orderId === '' || $signature === '') {
            return null;
        }
        $expected = self::digest($merchant.$orderId.$amount.$currency.$status.$this->secretHash());
        if (! hash_equals($expected, $signature)) {
            return null;
        }
        $outcome = match ($status) {
            '2' => GatewayOutcome::Paid,
            '0' => GatewayOutcome::Pending,
            '-1' => GatewayOutcome::Cancelled,
            '-2' => GatewayOutcome::Failed,
            '-3' => GatewayOutcome::Chargeback,
            default => null,
        };
        $minor = self::minor($amount);
        if ($outcome === null || $minor === null) {
            return null;
        }
        $reference = self::field($payload, 'payment_id');

        return new GatewayPayment(
            orderPublicId: $orderId,
            // A cancelled checkout may come without a payment id [A].
            reference: $reference !== '' ? $reference : "{$orderId}:{$status}",
            outcome: $outcome,
            amountMinor: $minor,
            currency: strtoupper($currency),
            method: self::field($payload, 'method') ?: null,
            raw: array_diff_key($payload, array_flip(self::CARD_FIELDS)),
        );
    }

    public function payments(string $orderPublicId): array
    {
        $body = $this->ask(fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout(15)->get($this->base().'/merchant/v1/payment/search', ['order_id' => $orderPublicId]));
        $status = (int) ($body['status'] ?? 0);
        if ($status === -1) {
            return [];
        }
        if ($status !== 1 || ! is_array($body['data'] ?? null)) {
            throw new GatewayUnavailable('PayHere did not list the payments: '.self::message($body));
        }

        $payments = [];
        foreach ($body['data'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $detail = is_array($row['amount_detail'] ?? null) ? $row['amount_detail'] : [];
            $minor = self::minor(self::decimalOf($detail['gross'] ?? $row['amount'] ?? null));
            $fee = self::minor(self::decimalOf($detail['fee'] ?? null));
            $method = is_array($row['payment_method'] ?? null) ? (string) ($row['payment_method']['method'] ?? '') : '';
            $payments[] = new GatewayPayment(
                orderPublicId: (string) ($row['order_id'] ?? $orderPublicId),
                reference: (string) ($row['payment_id'] ?? ''),
                outcome: match (strtoupper((string) ($row['status'] ?? ''))) {
                    // Refunds are ours to track (K-6-11): the money was received.
                    'RECEIVED', 'REFUND REQUESTED', 'REFUND PROCESSING', 'REFUNDED' => GatewayOutcome::Paid,
                    'CHARGEBACKED' => GatewayOutcome::Chargeback,
                    default => GatewayOutcome::Failed,
                },
                amountMinor: $minor ?? 0,
                currency: strtoupper((string) ($row['currency'] ?? $detail['currency'] ?? '')),
                method: $method !== '' ? $method : null,
                raw: ['payment_id' => $row['payment_id'] ?? null, 'status' => $row['status'] ?? null, 'date' => $row['date'] ?? null, 'source' => 'retrieval'],
                feeMinor: $fee,
            );
        }

        return array_values(array_filter($payments, static fn (GatewayPayment $payment): bool => $payment->reference !== ''));
    }

    public function refund(string $reference, ?int $amountMinor, string $reason): GatewayRefund
    {
        // No amount: the whole payment. A part is PayHere's `amount` ("100.50", "For partial refunds") [O].
        $request = ['payment_id' => $reference, 'description' => Text::truncate($reason, 250)];
        if ($amountMinor !== null) {
            $request['amount'] = self::decimal($amountMinor);
        }
        $body = $this->ask(fn (string $token): Response => Http::withToken($token)->acceptJson()->asJson()->timeout(20)->post($this->base().'/merchant/v1/payment/refund', $request));
        $status = (int) ($body['status'] ?? 0);

        return new GatewayRefund($status === 1, $status === 1 ? (string) ($body['data'] ?? '') : null, self::message($body));
    }

    public function checkoutHash(string $orderId, string $amount, string $currency): string
    {
        return self::digest($this->merchantId().$orderId.$amount.$currency.$this->secretHash());
    }

    /** "1500.00" from 150000 cents. */
    public static function decimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 150000 from "1500.00", "1500.5" or "1500"; null for anything else. */
    public static function minor(?string $amount): ?int
    {
        if ($amount === null || preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $amount, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '0', 2, '0');
    }

    /**
     * Calls the merchant API with a token, asking for a new one once if it was refused.
     *
     * @param  callable(string): Response  $call
     * @return array<string, mixed>
     */
    private function ask(callable $call): array
    {
        try {
            $response = $call($this->token());
            if ($response->status() === 401) {
                Cache::forget($this->tokenKey());
                $response = $call($this->token());
            }
        } catch (ConnectionException $e) {
            throw new GatewayUnavailable('PayHere could not be reached: '.$e->getMessage(), previous: $e);
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new GatewayUnavailable("PayHere answered {$response->status()}");
        }

        /** @var array<string, mixed> */
        return $response->json();
    }

    private function token(): string
    {
        $cached = Cache::get($this->tokenKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $appId = (string) config('billing.payhere.app_id');
        $appSecret = (string) config('billing.payhere.app_secret');
        if ($appId === '' || $appSecret === '') {
            throw new GatewayUnavailable('PayHere\'s merchant API is not set up (billing.payhere.app_id, app_secret)');
        }
        try {
            $response = Http::asForm()->withBasicAuth($appId, $appSecret)->acceptJson()->timeout(15)
                ->post($this->base().'/merchant/v1/oauth/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            throw new GatewayUnavailable('PayHere could not be reached: '.$e->getMessage(), previous: $e);
        }
        $token = (string) ($response->json('access_token') ?? '');
        if (! $response->successful() || $token === '') {
            throw new GatewayUnavailable("PayHere refused the merchant API's credentials ({$response->status()})");
        }
        // It lasts about 600 s: kept a little less.
        Cache::put($this->tokenKey(), $token, max(60, (int) ($response->json('expires_in') ?? 599) - 60));

        return $token;
    }

    private function tokenKey(): string
    {
        return 'billing:payhere:token:'.hash('sha256', (string) config('billing.payhere.app_id').($this->sandbox() ? ':sandbox' : ''));
    }

    private function base(): string
    {
        return $this->sandbox() ? 'https://sandbox.payhere.lk' : 'https://www.payhere.lk';
    }

    private function sandbox(): bool
    {
        return (bool) config('billing.payhere.sandbox', true);
    }

    private function merchantId(): string
    {
        return (string) config('billing.payhere.merchant_id');
    }

    private function secretHash(): string
    {
        return self::digest((string) config('billing.payhere.merchant_secret'));
    }

    /**
     * PayHere's digest: upper-case hex MD5. PayHere's protocol fixes it for the checkout's `hash`
     * and the callback's `md5sig` [O]; Marketeka does not choose it and uses it for nothing else.
     * The architecture tests forbid md5() so that no one reaches for it by habit; this is the one
     * place the protocol requires it. Signatures are compared with hash_equals.
     */
    private static function digest(string $text): string
    {
        return strtoupper(hash('md5', $text));
    }

    private function notifyUrl(): string
    {
        $url = (string) config('billing.payhere.notify_url');

        return $url !== '' ? $url : route('api.v1.billing.gateway.notify', ['gateway' => self::CODE]);
    }

    /** @param  array<string, mixed>  $payload */
    private static function field(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function decimalOf(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }

        return is_string($value) ? trim($value) : null;
    }

    /** @param  array<string, mixed>  $body */
    private static function message(array $body): string
    {
        return is_scalar($body['msg'] ?? null) ? (string) $body['msg'] : '';
    }
}
