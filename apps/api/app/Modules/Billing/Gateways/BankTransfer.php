<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Contracts\Gateway;
use App\Modules\Billing\Contracts\GatewayBuyer;
use App\Modules\Billing\Contracts\GatewayCheckout;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\GatewayRefund;
use App\Modules\Billing\Contracts\OrderData;
use LogicException;

/**
 * A bank transfer to Marketeka's own account (K-6-13, PAY-03), for business plans: the member
 * sends the order's total with its reference, and a staff member records it from the bank
 * statement (BankTransfers). It is a payment source in `payments.gateway`, never the gateway in
 * use: it has no page to pay on, sends no callbacks and keeps no records we can ask for. Money only
 * reaches Marketeka, for its own products (BR14).
 */
final readonly class BankTransfer implements Gateway
{
    public const string CODE = 'bank_transfer';

    public function code(): string
    {
        return self::CODE;
    }

    /**
     * Marketeka's account, from the server's settings (`billing.bank_transfer`); null until all of
     * it is filled in.
     *
     * @return array{bank: string, branch: string, account_name: string, account_number: string}|null
     */
    public static function account(): ?array
    {
        $account = [];
        foreach (['bank', 'branch', 'account_name', 'account_number'] as $key) {
            $value = trim((string) config("billing.bank_transfer.{$key}"));
            if ($value === '') {
                return null;
            }
            $account[$key] = $value;
        }

        return $account;
    }

    /**
     * A payment's method as an invoice prints it: "bank transfer" in the reader's language for one
     * made that way; a gateway's own word (VISA) as it is.
     */
    public static function methodName(mixed $method): ?string
    {
        return match (true) {
            $method === self::CODE => trans('billing::invoices.bank_transfer'),
            is_string($method) && $method !== '' => $method,
            default => null,
        };
    }

    public function checkout(OrderData $order, GatewayBuyer $buyer, string $returnUrl, string $cancelUrl): GatewayCheckout
    {
        throw new LogicException('A bank transfer has no page to pay on.');
    }

    public function verify(array $payload): ?GatewayPayment
    {
        return null;
    }

    public function payments(string $orderPublicId): array
    {
        return [];
    }

    /**
     * Nothing can send the money back for us: the staff member who approves the refund sends it,
     * by bank transfer, to the account it came from. The answer says so, and the refund is
     * written as given back so the ledger and the credit note are right [A].
     */
    public function refund(string $reference, ?int $amountMinor, string $reason): GatewayRefund
    {
        return new GatewayRefund(true, null, trans('billing::errors.bank_refund_by_hand'));
    }
}
