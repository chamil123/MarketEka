<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Events\BoostRefunded;
use App\Modules\Billing\Events\BoostRerun;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\Outage;
use App\Modules\Billing\Models\Refund;
use App\Modules\Listings\Contracts\AdPlacement;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PromotableAd;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fair-delivery rule (K-6-08; 13 §4.1): a boost runs for the time it was sold, or what it was
 * paid for comes back, without the member asking [A]:
 *
 * - A boost's time counts only while its ad is live. When the ad is off the site for a while
 *   (paused, in review after a change, returned, ended and not yet renewed), the time left waits,
 *   and runs when the ad is live again (at the next free place for a Top ad).
 * - A boost that waits longer than `billing.fair_delivery.wait_days` is given back for the share of
 *   its time it did not run: to the card that paid, or the free boost when it never ran.
 * - A boost paid for while its ad was already gone (sold, removed, deleted) is given back in full.
 * - Sold or removed for a rule while it runs or waits: it ends; the seller chose, or broke a rule.
 * - An outage staff record (the site or its search not working for at least
 *   `billing.fair_delivery.outage_minutes`) gives the boosts running then that time again, and
 *   the bumps done then are done again.
 *
 * The member is told each time (BoostRerun, BoostRefunded). Refunds go through the gateway with no
 * staff member: a rule, not a judgement (EloquentRefunds::notDelivered).
 */
final readonly class FairDelivery
{
    /** Off the site for a while: the boost's time waits for the ad to be live again. */
    private const array AWAY = [ListingStatus::Paused, ListingStatus::PendingReview, ListingStatus::Returned, ListingStatus::Expired];

    public function __construct(
        private AdPlacements $placements,
        private PromotionSlots $slots,
        private EloquentRefunds $refunds,
        private EloquentCredits $credits,
        private AuditLog $audit,
    ) {}

    /**
     * A paid boost whose ad is not live when it is delivered (Fulfilment, inside the payment's
     * transaction): it waits while the ad is away; it is given back in full, after the payment is
     * saved, when the ad is gone.
     */
    public function notLive(OrderItem $item, AdPlacement $placement, ?PromotableAd $ad, int $days, CarbonImmutable $now): void
    {
        if ($ad !== null && in_array($ad->status, self::AWAY, true)) {
            // A bump is one thing: 1 of 1, all of it waits.
            $minutes = $placement->lasts() ? $days * 1440 : 1;
            ListingPromotion::query()->create([
                'listing_id' => $item->listing_id,
                'product_id' => $item->product_id,
                'placement' => $placement,
                'order_item_id' => $item->id,
                'category_id' => $ad->categoryId,
                'district_id' => $ad->districtId,
                'starts_at' => $now,
                'ends_at' => $now->addMinutes($minutes),
                'status' => ListingPromotion::WAITING,
                'waiting_since' => $now,
                'remaining_minutes' => $minutes,
            ]);

            return;
        }
        $title = $ad->title ?? '';
        DB::afterCommit(fn () => $this->giveBack($item->fresh() ?? $item, null, 1, 1, $title));
    }

    /**
     * Every five minutes, with `billing:promotions`: starts the boosts that are due, makes those
     * whose ad went away wait, runs again those whose ad is back, and gives back those that waited
     * too long.
     *
     * @return array{started: int, waiting: int, restarted: int, ended: int, refunded: int}
     */
    public function run(CarbonImmutable $now): array
    {
        $counts = ['started' => 0, 'waiting' => 0, 'restarted' => 0, 'ended' => 0, 'refunded' => 0];

        ListingPromotion::query()->where('status', ListingPromotion::SCHEDULED)->where('starts_at', '<=', $now)
            ->lazyById(200)->each(function (ListingPromotion $promotion) use ($now, &$counts): void {
                if (! $promotion->ends_at->greaterThan($now)) {
                    $promotion->update(['status' => ListingPromotion::ENDED]);
                    $counts['ended']++;

                    return;
                }
                $ad = $this->placements->findById($promotion->listing_id);
                if ($ad !== null && $ad->live()) {
                    $promotion->update(['status' => ListingPromotion::ACTIVE]);
                    $this->placements->place($promotion->listing_id, $promotion->placement, $promotion->ends_at);
                    $counts['started']++;
                } elseif ($ad !== null && in_array($ad->status, self::AWAY, true)) {
                    $this->wait($promotion, self::minutes($promotion->starts_at, $promotion->ends_at), $now);
                    $counts['waiting']++;
                } else {
                    $promotion->update(['status' => ListingPromotion::ENDED]);
                    $counts['ended']++;
                }
            });

        $counts['ended'] += ListingPromotion::query()->where('status', ListingPromotion::ACTIVE)->where('ends_at', '<=', $now)->update(['status' => ListingPromotion::ENDED]);

        ListingPromotion::query()->where('status', ListingPromotion::ACTIVE)
            ->lazyById(200)->each(function (ListingPromotion $promotion) use ($now, &$counts): void {
                $ad = $this->placements->findById($promotion->listing_id);
                if ($ad !== null && $ad->live()) {
                    return;
                }
                $this->placements->withdraw($promotion->listing_id, $promotion->placement);
                if ($ad !== null && in_array($ad->status, self::AWAY, true)) {
                    $this->wait($promotion, self::minutes($now, $promotion->ends_at), $now);
                    $counts['waiting']++;
                } else {
                    $promotion->update(['status' => ListingPromotion::ENDED]);
                    $counts['ended']++;
                }
            });

        $limit = $now->subDays(max(1, (int) config('billing.fair_delivery.wait_days', 30)));
        ListingPromotion::query()->where('status', ListingPromotion::WAITING)
            ->lazyById(200)->each(function (ListingPromotion $promotion) use ($now, $limit, &$counts): void {
                $ad = $this->placements->findById($promotion->listing_id);
                if ($ad !== null && $ad->live()) {
                    $this->restart($promotion, $ad, $now);
                    $counts['restarted']++;
                } elseif ($ad === null || ! in_array($ad->status, self::AWAY, true)) {
                    $promotion->update(['status' => ListingPromotion::ENDED, 'waiting_since' => null, 'remaining_minutes' => null]);
                    $counts['ended']++;
                } elseif ($promotion->waiting_since !== null && ! $promotion->waiting_since->greaterThan($limit)) {
                    $item = OrderItem::query()->with(['order', 'product'])->find($promotion->order_item_id);
                    if ($item !== null) {
                        $this->giveBack($item, $promotion, (int) $promotion->remaining_minutes, $this->length($promotion, $item), $ad->title);
                        $counts['refunded']++;
                    }
                }
            });

        return $counts;
    }

    /**
     * Records an outage (staff, audited) and gives its time back: each boost that ran through at
     * least `billing.fair_delivery.outage_minutes` of it runs that much longer, or again now if it
     * ended; each bump done in it is done again. Outages may not overlap, so no time is given twice.
     *
     * @throws ValidationException what, starts_at, ends_at, reason
     */
    public function outage(string $what, CarbonImmutable $from, CarbonImmutable $to, int $staffId, string $reason): Outage
    {
        $reason = Text::normalize($reason);
        $now = CarbonImmutable::now();
        $errors = [];
        if (! in_array($what, Outage::WHAT, true)) {
            $errors['what'] = trans('billing::errors.outage_what');
        }
        if (! $to->greaterThan($from) || $to->greaterThan($now) || $from->lessThan($now->subDays(max(1, (int) config('billing.fair_delivery.outage_max_age_days', 30))))) {
            $errors['ends_at'] = trans('billing::errors.outage_times', ['days' => (int) config('billing.fair_delivery.outage_max_age_days', 30)]);
        } elseif (Outage::query()->where('starts_at', '<', $to)->where('ends_at', '>', $from)->exists()) {
            $errors['starts_at'] = trans('billing::errors.outage_overlaps');
        }
        if (Text::length($reason) < 10) {
            $errors['reason'] = trans('billing::errors.reason_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($what, $from, $to, $staffId, $reason, $now): Outage {
            $outage = Outage::query()->create(['what' => $what, 'starts_at' => $from, 'ends_at' => $to, 'reason' => $reason, 'recorded_by' => $staffId]);
            $minimum = max(1, (int) config('billing.fair_delivery.outage_minutes', 60));
            $extended = 0;
            $bumps = 0;

            if (self::minutes($from, $to) >= $minimum) {
                ListingPromotion::query()->whereIn('status', [ListingPromotion::ACTIVE, ListingPromotion::ENDED])
                    ->where('placement', '!=', AdPlacement::Bump->value)->where('starts_at', '<', $to)->where('ends_at', '>', $from)
                    ->lazyById(200)->each(function (ListingPromotion $promotion) use ($from, $to, $now, $minimum, &$extended): void {
                        $start = $promotion->starts_at->max($from);
                        $end = $promotion->ends_at->min($to);
                        $lost = self::minutes($start, $end);
                        if ($lost < $minimum) {
                            return;
                        }
                        $ad = $this->placements->findById($promotion->listing_id);
                        if ($ad === null) {
                            return;
                        }
                        if ($promotion->status === ListingPromotion::ACTIVE || $ad->live()) {
                            $extended++;
                            $until = ($promotion->status === ListingPromotion::ACTIVE ? $promotion->ends_at : $now)->addMinutes($lost);
                            $promotion->update(['status' => ListingPromotion::ACTIVE, 'ends_at' => $until, 'extended_minutes' => $promotion->extended_minutes + $lost]);
                            if ($ad->live()) {
                                $this->placements->place($promotion->listing_id, $promotion->placement, $until);
                            }
                            OrderItem::query()->whereKey($promotion->order_item_id)->update(['ends_at' => $until]);
                            $this->tell($promotion, $ad, $until);

                            return;
                        }
                        if (in_array($ad->status, self::AWAY, true)) {
                            $extended++;
                            $promotion->update(['extended_minutes' => $promotion->extended_minutes + $lost]);
                            $this->wait($promotion, $lost, $now);
                        }
                    });

                ListingPromotion::query()->where('placement', AdPlacement::Bump->value)->where('status', ListingPromotion::ENDED)
                    ->where('starts_at', '>=', $from)->where('starts_at', '<', $to)
                    ->lazyById(200)->each(function (ListingPromotion $promotion) use (&$bumps): void {
                        $ad = $this->placements->findById($promotion->listing_id);
                        if ($ad !== null && $ad->live()) {
                            $this->placements->bump($ad->listingId);
                            $bumps++;
                        }
                    });
            }

            $outage->update(['boosts_extended' => $extended, 'bumps_repeated' => $bumps]);
            $this->audit->record('billing.outage.recorded', 'billing_outage', $outage->id, after: [
                'what' => $what, 'starts_at' => $from->toIso8601ZuluString(), 'ends_at' => $to->toIso8601ZuluString(),
                'boosts_extended' => $extended, 'bumps_repeated' => $bumps,
            ], reason: $reason, actor: Actor::staff($staffId));

            return $outage;
        });
    }

    /** Takes the boost off the ad and keeps the time it has left. */
    private function wait(ListingPromotion $promotion, int $minutes, CarbonImmutable $now): void
    {
        $promotion->update(['status' => ListingPromotion::WAITING, 'waiting_since' => $now, 'remaining_minutes' => max(0, $minutes)]);
    }

    /** Runs a waiting boost's time left now, or from the next free place (a Top ad). */
    private function restart(ListingPromotion $promotion, PromotableAd $ad, CarbonImmutable $now): void
    {
        $item = OrderItem::query()->find($promotion->order_item_id);
        if (! $promotion->placement->lasts()) {
            $this->placements->bump($ad->listingId);
            $promotion->update(['status' => ListingPromotion::ENDED, 'starts_at' => $now, 'ends_at' => $now, 'waiting_since' => null, 'remaining_minutes' => null]);
            $item?->update(['starts_at' => $now, 'ends_at' => $now]);

            return;
        }
        $minutes = (int) $promotion->remaining_minutes;
        $start = $this->slots->startFor($ad, $promotion->placement, max(1, (int) ceil($minutes / 1440)), $now);
        $end = $start->addMinutes($minutes);
        $running = ! $start->greaterThan($now);
        $promotion->update([
            'status' => $running ? ListingPromotion::ACTIVE : ListingPromotion::SCHEDULED,
            'starts_at' => $start, 'ends_at' => $end, 'waiting_since' => null, 'remaining_minutes' => null,
        ]);
        if ($running) {
            $this->placements->place($ad->listingId, $promotion->placement, $end);
        }
        $item?->update(['starts_at' => $start, 'ends_at' => $end]);
        $this->tell($promotion, $ad, $end);
    }

    /**
     * Gives back the share of a boost it did not run (`$remaining` of `$total` minutes): the money
     * paid, through the gateway; the free boost used, when it never ran. A grant gives nothing back.
     */
    private function giveBack(OrderItem $item, ?ListingPromotion $promotion, int $remaining, int $total, string $title): void
    {
        $order = $item->order;
        $share = min(1, $remaining / max(1, $total));
        $owed = false;
        $amount = 0;
        $credit = false;
        if ($order->total_minor > 0) {
            // Owed once recorded; given back now if the gateway agrees, else staff finish it (an alert says so).
            $refund = $this->refunds->notDelivered($order->id, $item->id, (int) floor($order->total_minor * $share), 'A boost could not run as sold: the fair-delivery rule (K-6-08).');
            $owed = $refund !== null;
            $amount = $refund !== null && $refund->status === Refund::REFUNDED ? $refund->amountMinor : 0;
        } elseif ($order->offer === OrderOffer::Credit && $share >= 1) {
            $credit = $this->credits->giveBack($order->id);
        }
        $promotion?->update(['status' => $owed || $credit ? ListingPromotion::REFUNDED : ListingPromotion::ENDED, 'waiting_since' => null, 'remaining_minutes' => null]);
        if ($amount > 0 || $credit) {
            event(new BoostRefunded($order->user_id, $order->public_id, $title, $amount, $order->currency));
        }
    }

    /** A boost's whole time: its days and any time added after outages. */
    private function length(ListingPromotion $promotion, OrderItem $item): int
    {
        return $promotion->placement->lasts() ? (($item->product->duration_days ?? 0) * 1440) + $promotion->extended_minutes : 1;
    }

    private function tell(ListingPromotion $promotion, PromotableAd $ad, CarbonImmutable $until): void
    {
        $item = OrderItem::query()->with('order')->find($promotion->order_item_id);
        if ($item !== null) {
            event(new BoostRerun($item->order->user_id, $item->order->public_id, $ad->publicId, $ad->title, $until));
        }
    }

    private static function minutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return max(0, (int) floor(($to->getTimestamp() - $from->getTimestamp()) / 60));
    }
}
