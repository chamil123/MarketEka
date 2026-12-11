<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\GatewayUnavailable;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\ReconciliationData;
use App\Modules\Billing\Contracts\RefundData;
use App\Modules\Billing\Contracts\Refunds;
use App\Modules\Billing\Gateways\Gateways;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Reconciliation;
use App\Modules\Billing\Models\Refund;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Monitoring\Alerts;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds (K-6-11), with two people: one staff member asks, with a reason and the amount (all that
 * is left of the payment, or a part of it, in whole rupees [A]); another approves (or rejects), and
 * only then is the gateway asked to give it back. A payment can be refunded in parts, one open
 * request at a time. The fair-delivery rule (K-6-08) gives back what a boost that could not run as
 * sold was paid for, with no staff member: a rule, not a judgement [A]. Each step is audited. A
 * refund writes the ledger the other way, issues a credit note for an invoiced payment, and marks
 * the order refunded once the payment that paid it has all come back. Money goes back only to the
 * card that paid, through the gateway (BR14).
 */
final readonly class EloquentRefunds implements Refunds
{
    public function __construct(
        private Gateways $gateways,
        private Ledger $ledger,
        private Invoices $invoices,
        private AuditLog $audit,
        private Alerts $alerts,
    ) {}

    /** Asks for a payment, or a part of it, to be given back. One open request per payment. */
    public function request(string $orderPublicId, int $paymentId, int $staffId, string $reason, ?int $amountMinor = null): RefundData
    {
        $reason = $this->reasonOf($reason);

        return self::data(DB::transaction(function () use ($orderPublicId, $paymentId, $staffId, $reason, $amountMinor): Refund {
            $order = Order::query()->where('public_id', $orderPublicId)->first();
            $payment = $order === null ? null : Payment::query()->where('order_id', $order->id)->whereKey($paymentId)->lockForUpdate()->first();
            if ($order === null || $payment === null || ! in_array($payment->status, [Payment::CONFIRMED, Payment::MISMATCH], true)) {
                throw new ApiException('not_refundable', 'billing::errors.not_refundable', 409);
            }
            $open = Refund::query()->where('payment_id', $payment->id)->whereIn('status', [Refund::REQUESTED, Refund::FAILED])->exists();
            if ($open) {
                throw new ApiException('refund_exists', 'billing::errors.refund_exists', 409);
            }
            $left = self::left($payment);
            if ($left <= 0) {
                throw new ApiException('not_refundable', 'billing::errors.not_refundable', 409);
            }
            $amount = $amountMinor ?? $left;
            if ($amount < 100 || $amount > $left || $amount % 100 !== 0) {
                throw ValidationException::withMessages(['amount' => trans('billing::errors.refund_amount', ['max' => intdiv($left, 100)])]);
            }
            $refund = Refund::query()->create([
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'amount_minor' => $amount,
                'currency' => $payment->currency,
                'reason' => $reason,
                'status' => Refund::REQUESTED,
                'cause' => Refund::BY_STAFF,
                'requested_by' => $staffId,
            ]);
            $this->audit->record('billing.refund.requested', 'order', $order->id, after: [
                'refund' => $refund->public_id, 'payment' => $payment->gateway_reference, 'amount_minor' => $refund->amount_minor, 'whole' => $amount === $payment->amount_minor,
            ], reason: $reason, actor: Actor::staff($staffId));

            return $refund;
        }));
    }

    /**
     * Approves a request (or tries a failed one again) and asks the gateway. Never by the staff
     * member who asked (`same_person`).
     */
    public function approve(string $refundPublicId, int $staffId, string $reason): RefundData
    {
        $reason = $this->reasonOf($reason);
        $refund = Refund::query()->where('public_id', $refundPublicId)->with(['payment', 'order'])->first();
        if ($refund === null || ! in_array($refund->status, [Refund::REQUESTED, Refund::FAILED], true)) {
            throw new ApiException('refund_closed', 'billing::errors.refund_closed', 409);
        }
        if ($refund->requested_by === $staffId) {
            throw new ApiException('same_person', 'billing::errors.same_person', 409);
        }

        return self::data($this->execute($refund, $staffId, $reason, Actor::staff($staffId)));
    }

    /**
     * Gives back what a boost that could not run as sold was paid for (K-6-08): at most what is
     * left of the payment that paid the order, in whole rupees, with no staff member. Null when
     * nothing was paid for it (a free boost, a grant) or nothing is left. If the gateway cannot
     * be reached, the request stays open for staff to approve.
     */
    public function notDelivered(int $orderId, int $orderItemId, int $amountMinor, string $reason): ?RefundData
    {
        $refund = DB::transaction(function () use ($orderId, $orderItemId, $amountMinor, $reason): ?Refund {
            $payment = Payment::query()->where('order_id', $orderId)->where('status', Payment::CONFIRMED)->orderBy('id')->lockForUpdate()->first();
            if ($payment === null) {
                return null;
            }
            $open = Refund::query()->where('payment_id', $payment->id)->whereIn('status', [Refund::REQUESTED, Refund::FAILED])->sum('amount_minor');
            $amount = min($amountMinor, self::left($payment) - (int) $open);
            $amount -= $amount % 100;
            if ($amount < 100) {
                return null;
            }
            $refund = Refund::query()->create([
                'payment_id' => $payment->id,
                'order_id' => $orderId,
                'order_item_id' => $orderItemId,
                'amount_minor' => $amount,
                'currency' => $payment->currency,
                'reason' => $reason,
                'status' => Refund::REQUESTED,
                'cause' => Refund::NOT_DELIVERED,
                'requested_by' => null,
            ]);
            $this->audit->record('billing.refund.not_delivered', 'order', $orderId, after: [
                'refund' => $refund->public_id, 'payment' => $payment->gateway_reference, 'amount_minor' => $amount,
            ], reason: $reason, actor: Actor::system());

            return $refund;
        });
        if ($refund === null) {
            return null;
        }

        try {
            return self::data($this->execute($refund->load(['payment', 'order']), null, $reason, Actor::system()));
        } catch (ApiException $e) {
            report($e);
            $this->alerts->raise('billing_refund_waiting', 'A refund for a boost that could not run waits for staff', ['refund' => $refund->public_id]);

            return self::data($refund);
        }
    }

    /** Asks the gateway, then writes the answer: the ledger, the credit note and the order's status. */
    private function execute(Refund $refund, ?int $staffId, string $reason, Actor $actor): Refund
    {
        $gateway = $this->gateways->named($refund->payment->gateway);
        if ($gateway === null) {
            throw new ApiException('payments_closed', 'billing::errors.payments_closed', 409);
        }
        $whole = $refund->amount_minor === $refund->payment->amount_minor
            && ! Refund::query()->where('payment_id', $refund->payment_id)->where('status', Refund::REFUNDED)->exists();

        try {
            $answer = $gateway->refund($refund->payment->gateway_reference, $whole ? null : $refund->amount_minor, $refund->reason);
        } catch (GatewayUnavailable $e) {
            report($e);
            throw new ApiException('gateway_unavailable', 'billing::errors.gateway_unavailable', 503);
        }

        if (! $answer->done) {
            $this->alerts->raise('billing_refund_refused', 'The payment gateway refused a refund', ['refund' => $refund->public_id, 'message' => $answer->message]);
        }

        return DB::transaction(function () use ($refund, $staffId, $reason, $answer, $actor): Refund {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            $now = CarbonImmutable::now();
            $locked->update([
                'status' => $answer->done ? Refund::REFUNDED : Refund::FAILED,
                'approved_by' => $staffId,
                'decision_reason' => $reason,
                'gateway_reference' => $answer->reference,
                'gateway_message' => mb_substr($answer->message, 0, 250),
                'decided_at' => $now,
            ]);
            if ($answer->done) {
                $order = Order::query()->lockForUpdate()->findOrFail($refund->order_id);
                $this->ledger->refunded($order, $refund->payment, $refund->amount_minor, $now);
                $this->invoices->creditNote($locked);
                // The order is refunded when all of the payment that paid it has come back, not a part or a second payment.
                $paidBy = Payment::query()->where('order_id', $order->id)->where('status', Payment::CONFIRMED)->orderBy('id')->value('id');
                if ($order->status === OrderStatus::Paid && $paidBy === $refund->payment_id && self::left($refund->payment) <= 0) {
                    $order->update(['status' => OrderStatus::Refunded]);
                }
            }
            $this->audit->record($answer->done ? 'billing.refund.approved' : 'billing.refund.failed', 'order', $refund->order_id, after: [
                'refund' => $locked->public_id, 'gateway' => $answer->reference, 'message' => $answer->message, 'amount_minor' => $locked->amount_minor,
            ], reason: $reason, actor: $actor);

            return $locked;
        });
    }

    /** What is left of a payment to give back: its amount less what was refunded. */
    private static function left(Payment $payment): int
    {
        return $payment->amount_minor - (int) Refund::query()->where('payment_id', $payment->id)->where('status', Refund::REFUNDED)->sum('amount_minor');
    }

    /** Refuses a request, with a reason. */
    public function reject(string $refundPublicId, int $staffId, string $reason): RefundData
    {
        $reason = $this->reasonOf($reason);

        return self::data(DB::transaction(function () use ($refundPublicId, $staffId, $reason): Refund {
            $refund = Refund::query()->where('public_id', $refundPublicId)->lockForUpdate()->first();
            if ($refund === null || ! in_array($refund->status, [Refund::REQUESTED, Refund::FAILED], true)) {
                throw new ApiException('refund_closed', 'billing::errors.refund_closed', 409);
            }
            $refund->update(['status' => Refund::REJECTED, 'approved_by' => $staffId === $refund->requested_by ? null : $staffId, 'decision_reason' => $reason, 'decided_at' => CarbonImmutable::now()]);
            $this->audit->record('billing.refund.rejected', 'order', $refund->order_id, after: ['refund' => $refund->public_id], reason: $reason, actor: Actor::staff($staffId));

            return $refund;
        }));
    }

    public function list(TableQuery $query): TableResult
    {
        $rows = Refund::query()->with(['payment', 'order']);
        $status = $query->filter('status');
        if ($status !== null && in_array($status, [Refund::REQUESTED, Refund::REFUNDED, Refund::FAILED, Refund::REJECTED], true)) {
            $rows->where('status', $status);
        }
        $query->applySort($rows, ['created_at' => 'created_at']);

        return $query->paginate($rows, static fn (Refund $refund): RefundData => self::data($refund));
    }

    public function lastReconciliation(): ?ReconciliationData
    {
        $run = Reconciliation::query()->orderByDesc('id')->first();

        return $run === null ? null : new ReconciliationData($run->gateway, $run->status, $run->orders_checked, $run->recovered, $run->fees, $run->problems, $run->started_at, $run->finished_at);
    }

    private static function data(Refund $refund): RefundData
    {
        $refund->loadMissing(['payment', 'order']);

        return new RefundData(
            publicId: $refund->public_id,
            orderPublicId: $refund->order->public_id,
            memberId: $refund->order->user_id,
            paymentReference: $refund->payment->gateway_reference,
            amountMinor: $refund->amount_minor,
            currency: $refund->currency,
            reason: $refund->reason,
            status: $refund->status,
            requestedBy: $refund->requested_by,
            approvedBy: $refund->approved_by,
            decisionReason: $refund->decision_reason,
            gatewayReference: $refund->gateway_reference,
            gatewayMessage: $refund->gateway_message,
            createdAt: $refund->created_at,
            decidedAt: $refund->decided_at,
            cause: $refund->cause,
        );
    }

    private function reasonOf(string $reason): string
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }

        return $reason;
    }
}
