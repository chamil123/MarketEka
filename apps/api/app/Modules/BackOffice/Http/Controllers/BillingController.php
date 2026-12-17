<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Billing\Contracts\OrderData;
use App\Modules\Billing\Contracts\OrderItemData;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\OutageData;
use App\Modules\Billing\Contracts\Outages;
use App\Modules\Billing\Contracts\PaymentData;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PriceData;
use App\Modules\Billing\Contracts\ProductData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Contracts\PromoCodeData;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Contracts\PromoTerms;
use App\Modules\Billing\Contracts\RefundData;
use App\Modules\Billing\Contracts\Refunds;
use App\Modules\Billing\Contracts\RevenueMonth;
use App\Modules\Billing\Contracts\RevenueReport;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Billing for staff (K-6-01, K-6-02).
 *
 * - Prices: each product's price in force and those to come, for every ad and per top category.
 *   A new price is published ahead (BR9: the form says the first day it may start); one that has
 *   not started can be withdrawn. Both need a reason and are audited. A price is never edited.
 * - Orders: every order, newest first; and a boost given free to a live ad, with a reason.
 * - Promo codes (K-6-10): published with their terms, which never change; stopped with a reason.
 * - Payments and refunds (K-6-03, K-6-11): each order's payments; a refund is asked for by one staff
 *   member and approved or rejected by another (two people), then sent to the gateway. The latest
 *   daily check against the gateway (K-6-04) shows above the orders. A payment can be refunded in
 *   parts; the fair-delivery rule's refunds (K-6-08) show as asked for by no one.
 * - Outages (K-6-08): staff record when the site or its search did not work; the boosts that ran
 *   through it get the time again.
 */
final readonly class BillingController
{
    public function __construct(
        private PriceBook $prices,
        private Orders $orders,
        private Categories $categories,
        private Markets $markets,
        private Members $members,
        private StaffAccounts $staff,
        private AdPlacements $ads,
        private LocalTimes $times,
        private PromoCodes $promos,
        private Refunds $refunds,
        private Outages $outages,
        private RevenueReport $revenue,
    ) {}

    public function prices(): Response
    {
        $locale = Locale::current();
        $zone = $this->markets->default()->timezone;
        $groups = [];
        foreach ($this->categories->tops() as $top) {
            $groups[$top->categoryId] = self::name($top, $locale);
        }

        return Inertia::render('billing/Prices', [
            'products' => array_map(fn (ProductData $product): array => [
                'code' => $product->code,
                'kind' => $product->kind->value,
                'name' => $product->name,
                'description' => $product->description,
                'active' => $product->active,
                'prices' => array_map(fn (PriceData $price): array => [
                    'id' => $price->id,
                    'group' => $price->categoryId === null ? null : ($groups[$price->categoryId] ?? (string) $price->categoryId),
                    'amount' => $this->money($price->amountMinor, $price->currency, $locale),
                    'from' => $this->times->dateTime($price->effectiveFrom),
                    'current' => $price->current,
                    'cancel_url' => $price->current ? null : route('backoffice.billing.prices.cancel', $price->id, false),
                ], $product->prices),
            ], array_values(array_filter($this->prices->products(), static fn (ProductData $p): bool => $p->active))),
            'groups' => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($groups), array_values($groups)),
            'earliest' => $this->prices->earliestStart()->format('Y-m-d'),
            'today' => CarbonImmutable::now()->setTimezone($zone)->format('Y-m-d'),
            'notice_days' => (int) config('catalogue.price_notice_days', 30),
            'store_url' => route('backoffice.billing.prices.store', [], false),
        ]);
    }

    public function schedulePrice(Request $request): RedirectResponse
    {
        $codes = array_map(static fn (ProductData $p): string => $p->code, $this->prices->products());
        $data = $request->validate([
            'product' => ['required', 'string', Rule::in($codes)],
            'category_id' => ['nullable', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $startsOn = CarbonImmutable::createFromFormat('Y-m-d', (string) $data['starts_on'], $this->markets->default()->timezone);
        if ($startsOn === null) {
            abort(422);
        }

        $price = $this->prices->schedule(
            (string) $data['product'],
            isset($data['category_id']) ? (int) $data['category_id'] : null,
            (int) $data['amount'],
            $startsOn->startOfDay(),
            $staff->id,
            (string) $data['reason'],
        );

        return redirect()->route('backoffice.billing.prices')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.scheduled', [
            'amount' => $this->money($price->amountMinor, $price->currency, Locale::current()),
            'from' => $this->times->dateTime($price->effectiveFrom),
        ])]);
    }

    public function cancelPrice(Request $request, int $id): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $cancelled = $this->prices->cancel($id, $staff->id, (string) $request->input('reason', ''));

        return redirect()->route('backoffice.billing.prices')->with('status', $cancelled
            ? ['tone' => 'success', 'message' => __('backoffice::billing.done.cancelled')]
            : ['tone' => 'error', 'message' => __('backoffice::billing.done.not_cancelled')]);
    }

    public function orders(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['created_at', 'total'], filterable: ['status', 'offer'], defaultSort: 'created_at', defaultDirection: 'desc');
        $locale = Locale::current();
        $viewer = CurrentStaff::of($request) ?? abort(403);
        $result = $this->orders->list($query);
        $grantors = $this->staff->names(array_values(array_unique(array_filter(array_map(static fn (OrderData $o): ?int => $o->grantedBy, $result->rows)))));

        return Inertia::render('billing/Orders', [
            'orders' => $result->map(function (OrderData $order) use ($locale, $viewer, $grantors): array {
                $member = $this->members->find($order->memberId);

                return [
                    'id' => $order->publicId,
                    'status' => $order->status->value,
                    'offer' => $order->offer?->value,
                    'items' => array_map(function (OrderItemData $item): array {
                        $ad = $item->listingId === null ? null : $this->ads->findById($item->listingId);

                        return [
                            'product' => $item->productName,
                            'ad' => $ad === null ? null : ['id' => $ad->publicId, 'title' => $ad->title],
                            'starts_at' => $item->startsAt === null ? null : $this->times->dateTime($item->startsAt),
                            'ends_at' => $item->endsAt === null || $item->startsAt?->equalTo($item->endsAt) ? null : $this->times->dateTime($item->endsAt),
                        ];
                    }, $order->items),
                    'price' => $this->money($order->subtotalMinor, $order->currency, $locale),
                    'total' => $this->money($order->totalMinor, $order->currency, $locale),
                    'member' => $member === null ? null : [
                        'name' => $member->displayName,
                        'url' => $viewer->can(StaffPermission::UsersView) ? route('backoffice.members.show', $member->publicId, false) : null,
                    ],
                    'granted_by' => $order->grantedBy === null ? null : ($grantors[$order->grantedBy] ?? null),
                    'reason' => $order->grantReason,
                    'created_at' => $this->times->dateTime($order->createdAt),
                    // A plan to be paid by bank transfer (K-6-13): the reference the member writes on it,
                    // and, while the money is awaited, where an administrator records the transfer.
                    'bank' => $order->payReference === null ? null : [
                        'reference' => $order->payReference,
                        // The form's amount, in whole rupees: only the exact total pays the order.
                        'amount' => intdiv($order->totalMinor, 100),
                        'amount_label' => $this->money($order->totalMinor, $order->currency, $locale),
                        'confirm_url' => $order->awaitsBankTransfer && $viewer->can(StaffPermission::BillingPayments)
                            ? route('backoffice.billing.bank.confirm', $order->publicId, false) : null,
                        'waiting' => $order->awaitsBankTransfer,
                    ],
                    'payments' => array_map(fn (PaymentData $payment): array => [
                        'id' => $payment->id,
                        'reference' => $payment->reference,
                        'method' => $payment->method,
                        'amount' => $this->money($payment->amountMinor, $payment->currency, $locale),
                        'status' => $payment->status,
                        'refund' => $payment->refund,
                        'refunded' => $payment->refundedMinor > 0 ? $this->money($payment->refundedMinor, $payment->currency, $locale) : null,
                        // What can still be given back, in whole rupees: the refund form's most and first value.
                        'left' => intdiv($payment->left(), 100),
                        'refund_url' => $payment->refundable() ? route('backoffice.billing.refunds.request', $order->publicId, false) : null,
                    ], $order->payments),
                ];
            })->toArray(),
            'reconciliation' => $this->reconciliation(),
            'query' => $query->toArray(),
            'statuses' => OrderStatus::values(),
            'offers' => [...OrderOffer::values(), 'none'],
            'boosts' => array_map(static fn (ProductData $p): array => ['code' => $p->code, 'name' => $p->name], array_values(array_filter(
                $this->prices->products(ProductKind::Boost),
                static fn (ProductData $p): bool => $p->active,
            ))),
            'grant_url' => $viewer->can(StaffPermission::BillingGrant) ? route('backoffice.billing.grant', [], false) : null,
            // The latest day a bank transfer can have arrived: today, in market time.
            'today' => CarbonImmutable::now()->setTimezone($this->markets->default()->timezone)->format('Y-m-d'),
        ]);
    }

    /**
     * Records a bank transfer that reached Marketeka's account for an order (K-6-13): the order is
     * paid and delivered. Audited by Billing.
     */
    public function confirmBankTransfer(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'bank_reference' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'integer', 'min:1'],
            'received_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $order = $this->orders->confirmBankTransfer($id, $staff->id, (string) $data['bank_reference'], (int) $data['amount'], (string) $data['received_on']);

        return redirect()->route('backoffice.billing.orders')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.bank_confirmed', [
            'reference' => $order->payReference ?? '',
            'product' => $order->items[0]->productName ?? '',
        ])]);
    }

    /** Asks for a payment of an order to be given back; another staff member decides. */
    public function requestRefund(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['payment' => ['required', 'integer'], 'amount' => ['nullable', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:2000']]);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            // Whole rupees from the form; nothing given: all that is left of the payment.
            $this->refunds->request($id, (int) $data['payment'], $staff->id, (string) $data['reason'], isset($data['amount']) ? (int) $data['amount'] * 100 : null);
        } catch (ApiException $e) {
            return redirect()->route('backoffice.billing.orders')->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.billing.refunds')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.refund_requested')]);
    }

    public function refunds(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['created_at'], filterable: ['status'], defaultSort: 'created_at', defaultDirection: 'desc');
        $locale = Locale::current();
        $viewer = CurrentStaff::of($request) ?? abort(403);
        $result = $this->refunds->list($query);
        $names = $this->staff->names(array_values(array_unique(array_filter(array_merge(
            array_map(static fn (RefundData $r): ?int => $r->requestedBy, $result->rows),
            array_map(static fn (RefundData $r): ?int => $r->approvedBy, $result->rows),
        )))));
        $decides = $viewer->can(StaffPermission::BillingRefunds);

        return Inertia::render('billing/Refunds', [
            'refunds' => $result->map(function (RefundData $refund) use ($locale, $names, $viewer, $decides): array {
                $open = in_array($refund->status, ['requested', 'failed'], true);

                return [
                    'id' => $refund->publicId,
                    'order' => $refund->orderPublicId,
                    'payment' => $refund->paymentReference,
                    'amount' => $this->money($refund->amountMinor, $refund->currency, $locale),
                    'status' => $refund->status,
                    'reason' => $refund->reason,
                    'cause' => $refund->cause,
                    'requested_by' => $refund->requestedBy === null ? null : ($names[$refund->requestedBy] ?? null),
                    'decided_by' => $refund->approvedBy === null ? null : ($names[$refund->approvedBy] ?? null),
                    'decision_reason' => $refund->decisionReason,
                    'gateway_message' => $refund->gatewayMessage,
                    'created_at' => $this->times->dateTime($refund->createdAt),
                    'decided_at' => $refund->decidedAt === null ? null : $this->times->dateTime($refund->decidedAt),
                    // Two people: never the one who asked.
                    'approve_url' => $open && $decides && $refund->requestedBy !== $viewer->id ? route('backoffice.billing.refunds.approve', $refund->publicId, false) : null,
                    'reject_url' => $open && $decides ? route('backoffice.billing.refunds.reject', $refund->publicId, false) : null,
                ];
            })->toArray(),
            'query' => $query->toArray(),
            'statuses' => ['requested', 'refunded', 'failed', 'rejected'],
        ]);
    }

    public function approveRefund(Request $request, string $id): RedirectResponse
    {
        return $this->decideRefund($request, fn (int $staffId, string $reason): RefundData => $this->refunds->approve($id, $staffId, $reason));
    }

    public function rejectRefund(Request $request, string $id): RedirectResponse
    {
        return $this->decideRefund($request, fn (int $staffId, string $reason): RefundData => $this->refunds->reject($id, $staffId, $reason));
    }

    /** @param  callable(int, string): RefundData  $decide */
    private function decideRefund(Request $request, callable $decide): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $refund = $decide($staff->id, (string) $request->input('reason', ''));
        } catch (ApiException $e) {
            return redirect()->route('backoffice.billing.refunds')->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }
        $tone = $refund->status === 'failed' ? 'error' : 'success';

        return redirect()->route('backoffice.billing.refunds')->with('status', ['tone' => $tone, 'message' => __("backoffice::billing.done.refund_{$refund->status}", ['message' => $refund->gatewayMessage ?? ''])]);
    }

    /**
     * Revenue by month (K-6-12, ADM-07), from the ledger only: the last `billing.revenue.months`
     * months in the market's time, the current one first, and their total. Figures to read; nothing
     * to change.
     */
    public function revenue(): Response
    {
        $locale = Locale::current();
        $months = $this->revenue->months((int) config('billing.revenue.months', 12));
        $currency = $months[0]->currency ?? $this->markets->default()->currency->code;
        $sum = static fn (callable $of): int => array_sum(array_map($of, $months));
        $row = fn (int $sales, int $refunded, int $tax, int $fees, int $payments, int $refunds): array => [
            'sales' => $this->money($sales, $currency, $locale),
            'refunded' => $this->money($refunded, $currency, $locale),
            'net' => $this->money($sales - $refunded, $currency, $locale),
            'tax' => $this->money($tax, $currency, $locale),
            'fees' => $this->money($fees, $currency, $locale),
            'payments' => $payments,
            'refunds' => $refunds,
        ];

        return Inertia::render('billing/Revenue', [
            'months' => array_map(static fn (RevenueMonth $m): array => [
                'month' => $m->month,
                ...$row($m->salesMinor, $m->refundedMinor, $m->taxMinor, $m->feesMinor, $m->payments, $m->refunds),
                'empty' => $m->salesMinor === 0 && $m->refundedMinor === 0 && $m->feesMinor === 0 && $m->taxMinor === 0,
            ], $months),
            'total' => $row(
                $sum(static fn (RevenueMonth $m): int => $m->salesMinor),
                $sum(static fn (RevenueMonth $m): int => $m->refundedMinor),
                $sum(static fn (RevenueMonth $m): int => $m->taxMinor),
                $sum(static fn (RevenueMonth $m): int => $m->feesMinor),
                $sum(static fn (RevenueMonth $m): int => $m->payments),
                $sum(static fn (RevenueMonth $m): int => $m->refunds),
            ),
            'timezone' => $this->markets->default()->timezone,
        ]);
    }

    /** Outages recorded (K-6-08), the newest first, and the form to record one. */
    public function outages(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['starts_at'], filterable: [], defaultSort: 'starts_at', defaultDirection: 'desc');
        $viewer = CurrentStaff::of($request) ?? abort(403);
        $result = $this->outages->list($query);
        $names = $this->staff->names(array_values(array_unique(array_map(static fn (OutageData $o): int => $o->recordedBy, $result->rows))));

        return Inertia::render('billing/Outages', [
            'outages' => $result->map(fn (OutageData $outage): array => [
                'id' => $outage->publicId,
                'what' => $outage->what,
                'starts_at' => $this->times->dateTime($outage->startsAt),
                'ends_at' => $this->times->dateTime($outage->endsAt),
                'reason' => $outage->reason,
                'recorded_by' => $names[$outage->recordedBy] ?? null,
                'boosts_extended' => $outage->boostsExtended,
                'bumps_repeated' => $outage->bumpsRepeated,
            ])->toArray(),
            'query' => $query->toArray(),
            'minutes' => (int) config('billing.fair_delivery.outage_minutes', 60),
            'max_age_days' => (int) config('billing.fair_delivery.outage_max_age_days', 30),
            'now' => CarbonImmutable::now()->setTimezone($this->markets->default()->timezone)->format('Y-m-d\TH:i'),
            'record_url' => $viewer->can(StaffPermission::BillingGrant) ? route('backoffice.billing.outages.record', [], false) : null,
        ]);
    }

    /** Records an outage, in the market's time (the form's), with a reason; its time goes back to the boosts. */
    public function recordOutage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'what' => ['required', Rule::in(['site', 'search'])],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $zone = $this->markets->default()->timezone;
        $outage = $this->outages->record(
            (string) $data['what'],
            CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $data['starts_at'], $zone)?->utc() ?? abort(422),
            CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $data['ends_at'], $zone)?->utc() ?? abort(422),
            $staff->id,
            (string) $data['reason'],
        );

        return redirect()->route('backoffice.billing.outages')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.outage_recorded', ['boosts' => $outage->boostsExtended, 'bumps' => $outage->bumpsRepeated])]);
    }

    /** @return array{status: string, started_at: string, checked: int, recovered: int, problems: list<array{order: string, problem: string}>}|null */
    private function reconciliation(): ?array
    {
        $run = $this->refunds->lastReconciliation();

        return $run === null ? null : [
            'status' => $run->status,
            'started_at' => $this->times->dateTime($run->startedAt),
            'checked' => $run->ordersChecked,
            'recovered' => $run->recovered,
            'problems' => array_map(static fn (array $p): array => ['order' => $p['order'], 'problem' => $p['problem']], array_slice($run->problems, 0, 20)),
        ];
    }

    public function grant(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'listing' => ['required', 'string', 'max:500'],
            'product' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $staff = CurrentStaff::of($request) ?? abort(403);
        // A link to the ad or its id: the id is the last 26 letters and digits of its address.
        $listing = preg_match('~([0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26})/?(?:[?#].*)?$~', trim((string) $data['listing']), $m) === 1 ? strtoupper($m[1]) : '';

        $order = $this->orders->grantBoost($listing, (string) $data['product'], $staff->id, (string) $data['reason']);
        $item = $order->items[0] ?? null;

        return redirect()->route('backoffice.billing.orders')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.granted', [
            'product' => $item->productName ?? '',
            'from' => $item?->startsAt === null ? '' : $this->times->dateTime($item->startsAt),
        ])]);
    }

    public function promos(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['created_at', 'code'], filterable: ['state'], defaultSort: 'created_at', defaultDirection: 'desc');
        $locale = Locale::current();
        $products = [];
        foreach ($this->prices->products() as $product) {
            if ($product->active) {
                $products[$product->code] = $product->name;
            }
        }
        $result = $this->promos->list($query);
        $authors = $this->staff->names(array_values(array_unique(array_map(static fn (PromoCodeData $p): int => $p->createdBy, $result->rows))));
        $zone = $this->markets->default()->timezone;

        return Inertia::render('billing/Promos', [
            'codes' => $result->map(fn (PromoCodeData $promo): array => [
                'id' => $promo->id,
                'code' => $promo->code,
                'discount' => $promo->percentOff !== null ? $promo->percentOff.'%' : $this->money((int) $promo->amountOffMinor, $promo->currency, $locale),
                'products' => $promo->products === null ? null : array_map(static fn (string $code): string => $products[$code] ?? $code, $promo->products),
                'starts_at' => $this->times->dateTime($promo->startsAt),
                'ends_at' => $promo->endsAt === null ? null : $this->times->dateTime($promo->endsAt),
                'uses' => $promo->uses,
                'max_uses' => $promo->maxUses,
                'per_member' => $promo->perMember,
                'note' => $promo->note,
                'by' => $authors[$promo->createdBy] ?? null,
                'state' => $promo->state,
                'stop_url' => in_array($promo->state, ['open', 'upcoming'], true) ? route('backoffice.billing.promos.stop', $promo->id, false) : null,
            ])->toArray(),
            'query' => $query->toArray(),
            'states' => ['open', 'upcoming', 'ended', 'stopped'],
            'products' => array_map(static fn (string $code, string $name): array => ['code' => $code, 'name' => $name], array_keys($products), array_values($products)),
            'today' => CarbonImmutable::now()->setTimezone($zone)->format('Y-m-d'),
            'store_url' => route('backoffice.billing.promos.store', [], false),
        ]);
    }

    public function storePromo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'kind' => ['required', Rule::in(['percent', 'amount'])],
            'value' => ['required', 'integer', 'min:1'],
            'products' => ['nullable', 'array'],
            'products.*' => ['string', 'max:40'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'per_member' => ['required', 'integer', 'min:1', 'max:100'],
            'note' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $zone = $this->markets->default()->timezone;
        $startsOn = CarbonImmutable::createFromFormat('Y-m-d', (string) $data['starts_on'], $zone);
        $endsOn = isset($data['ends_on']) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['ends_on'], $zone) : null;
        if ($startsOn === null) {
            abort(422);
        }
        /** @var list<string> $products */
        $products = array_values(array_map('strval', (array) ($data['products'] ?? [])));
        $promo = $this->promos->create(new PromoTerms(
            code: (string) $data['code'],
            percentOff: $data['kind'] === 'percent' ? (int) $data['value'] : null,
            amountOffRupees: $data['kind'] === 'amount' ? (int) $data['value'] : null,
            products: $products === [] ? null : $products,
            // From the start of the first day to the end of the last, in the market's time.
            startsAt: $startsOn->startOfDay()->utc(),
            endsAt: $endsOn?->addDay()->startOfDay()->utc(),
            maxUses: isset($data['max_uses']) ? (int) $data['max_uses'] : null,
            perMember: (int) $data['per_member'],
            note: (string) $data['note'],
        ), $staff->id, (string) $data['reason']);

        return redirect()->route('backoffice.billing.promos')->with('status', ['tone' => 'success', 'message' => __('backoffice::billing.done.promo_created', ['code' => $promo->code])]);
    }

    public function stopPromo(Request $request, int $id): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $stopped = $this->promos->stop($id, $staff->id, (string) $request->input('reason', ''));

        return redirect()->route('backoffice.billing.promos')->with('status', $stopped
            ? ['tone' => 'success', 'message' => __('backoffice::billing.done.promo_stopped')]
            : ['tone' => 'error', 'message' => __('backoffice::billing.done.promo_not_stopped')]);
    }

    private function money(int $minor, string $currency, Locale $locale): string
    {
        return MoneyFormatter::format(Money::ofMinor($minor, $currency), $locale);
    }

    private static function name(PostingRules $category, Locale $locale): string
    {
        $path = $category->path;
        $names = $path === [] ? [] : $path[array_key_last($path)];

        return (string) ($names[$locale->value] ?? $names['en'] ?? $category->slug);
    }
}
