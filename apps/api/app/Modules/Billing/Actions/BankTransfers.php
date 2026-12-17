<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Gateways\BankTransfer;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Features\Features;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A business plan paid by bank transfer (K-6-13, PAY-03). The member places the order and is shown
 * Marketeka's account and the order's reference; the order waits `billing.bank_transfer.days`. A
 * staff member who reads the bank statement records the transfer: its reference at the bank, the
 * amount and the day. Only the order's exact total pays it [A]: any other amount is sent back by
 * hand and nothing is recorded. From there it is a payment like any other (RecordPayment): the
 * ledger, the invoice and the plan. One bank reference pays one order, once. Audited.
 */
final readonly class BankTransfers
{
    /** Letters and digits that are not mistaken for each other when read from a screen. */
    private const string ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private Features $features,
        private RecordPayment $record,
        private AuditLog $audit,
        private Markets $markets,
    ) {}

    /** The choice is offered: the switch is on and the account is filled in. */
    public function open(): bool
    {
        return $this->features->enabled('bank_transfer') && BankTransfer::account() !== null;
    }

    /** Marks a new pending order as one to be paid by bank transfer, with its reference. */
    public function start(Order $order): Order
    {
        if ($order->status !== OrderStatus::Pending || $order->pay_reference !== null) {
            return $order;
        }
        do {
            $reference = 'MK';
            for ($i = 0; $i < 8; $i++) {
                $reference .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Order::query()->where('pay_reference', $reference)->exists());
        $order->update(['pay_by' => BankTransfer::CODE, 'pay_reference' => $reference]);

        return $order;
    }

    /** Until when the order waits for the money. */
    public static function payUntil(Order $order): CarbonImmutable
    {
        return $order->created_at->addDays(max(1, (int) config('billing.bank_transfer.days', 7)));
    }

    /**
     * What the member needs to make the transfer, while the order waits and the account is known.
     *
     * @return array{bank: string, branch: string, account_name: string, account_number: string, reference: string, amount_minor: int, currency: string, pay_until: string, confirm_days: int}|null
     */
    public function instructions(Order $order): ?array
    {
        $account = BankTransfer::account();
        if ($account === null || $order->pay_by !== BankTransfer::CODE || $order->pay_reference === null || $order->status !== OrderStatus::Pending) {
            return null;
        }

        return [
            ...$account,
            'reference' => $order->pay_reference,
            'amount_minor' => $order->total_minor,
            'currency' => $order->currency,
            'pay_until' => self::payUntil($order)->toIso8601ZuluString(),
            'confirm_days' => max(1, (int) config('billing.bank_transfer.confirm_days', 2)),
        ];
    }

    /** Staff may record a transfer for it: placed for a bank transfer, and not paid yet. */
    public static function awaiting(Order $order): bool
    {
        return $order->pay_by === BankTransfer::CODE && in_array($order->status, [OrderStatus::Pending, OrderStatus::Cancelled], true);
    }

    /**
     * Records a transfer seen on the bank statement. An order that expired while the money was on
     * its way is still delivered. Throws a ValidationException (`order`, `bank_reference`,
     * `amount`, `received_on`) when it cannot.
     */
    public function confirm(string $orderPublicId, int $staffId, string $bankReference, int $amountRupees, string $receivedOn): Payment
    {
        $order = Order::query()->where('public_id', $orderPublicId)->first();
        if ($order === null || ! self::awaiting($order)) {
            throw ValidationException::withMessages(['order' => trans('billing::errors.bank_not_waiting')]);
        }
        $bankReference = Text::normalize($bankReference);
        if (Text::length($bankReference) < 4 || Text::length($bankReference) > 64) {
            throw ValidationException::withMessages(['bank_reference' => trans('billing::errors.bank_reference')]);
        }
        if ($amountRupees * 100 !== $order->total_minor) {
            throw ValidationException::withMessages(['amount' => trans('billing::errors.bank_amount', ['amount' => number_format(intdiv($order->total_minor, 100))])]);
        }
        $timezone = $this->markets->default()->timezone;
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $receivedOn, $timezone);
        } catch (InvalidFormatException) {
            $day = null;
        }
        $today = CarbonImmutable::now($timezone)->startOfDay();
        if ($day === null || $day->format('Y-m-d') !== $receivedOn || $day->greaterThan($today) || $day->lessThan($order->created_at->setTimezone($timezone)->startOfDay())) {
            throw ValidationException::withMessages(['received_on' => trans('billing::errors.bank_received_on')]);
        }
        if (Payment::query()->where('gateway', BankTransfer::CODE)->where('gateway_reference', $bankReference)->exists()) {
            throw ValidationException::withMessages(['bank_reference' => trans('billing::errors.bank_reference_used')]);
        }

        return DB::transaction(function () use ($order, $staffId, $bankReference, $receivedOn): Payment {
            $payment = $this->record->record(BankTransfer::CODE, new GatewayPayment(
                $order->public_id, $bankReference, GatewayOutcome::Paid, $order->total_minor, $order->currency, BankTransfer::CODE,
                ['received_on' => $receivedOn, 'recorded_by' => $staffId, 'order_reference' => $order->pay_reference],
            ));
            if ($payment === null || $payment->status !== Payment::CONFIRMED) {
                throw ValidationException::withMessages(['order' => trans('billing::errors.bank_not_waiting')]);
            }
            $this->audit->record('billing.bank_transfer.confirmed', 'order', $order->id, after: [
                'order_reference' => $order->pay_reference, 'bank_reference' => $bankReference, 'amount_minor' => $payment->amount_minor, 'received_on' => $receivedOn,
            ], actor: Actor::staff($staffId));

            return $payment;
        });
    }
}
