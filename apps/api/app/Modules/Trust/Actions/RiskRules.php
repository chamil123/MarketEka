<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Catalogue\Contracts\ScreeningTerms;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Contracts\SubmittedAd;
use App\Modules\Trust\Contracts\RiskRule;
use App\Modules\Trust\Contracts\RiskSignal;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Text;

/**
 * The risk rules v1 (K-2-17, TRS-03; config/risk.php): what in an ad sent for review should make
 * a person read it before buyers do. Each rule that fires gives a signal with the published rule
 * it hints at; staff still choose the rule of their decision (BR7).
 *
 *   screening_term       a term of the policy pack in the title or description (its own rule: P01…, F02)
 *   contact_in_text      a phone number or e-mail address in them (C06)
 *   link_in_text         a web address in them (C06)
 *                        The posting form already refuses both (ContactDetails, the same check);
 *                        these catch ads that reach review another way (loaded for a business, K-L-05).
 *   price_outside_range  a price outside the category's range, confirmed by the seller (C05)
 *   burst                many new ads from the seller in a few minutes
 *   earlier_removal      another of the seller's ads removed by staff in the strike window
 *   new_seller           a new account, or a first ad, in a launch category
 *   photo_reused         a photo of the ad is also on an ad of another account (K-7-07; C04). The
 *                        same picture by its perceptual hash: no model reads the photo.
 *
 * Not yet: a price far below comparable ads (07 §5 "once enough data exists"; AI-03 needs 30 per
 * group), numbers written in words.
 */
final class RiskRules
{
    /** Longest part of the text kept as what was found. */
    private const int MATCH_LENGTH = 60;

    public function __construct(
        private readonly ScreeningTerms $terms,
        private readonly ListingRisk $ads,
        private readonly Members $members,
    ) {}

    /** @return list<RiskSignal> */
    public function signals(SubmittedAd $ad, ?PostingRules $category): array
    {
        $signals = $this->inText($ad);
        foreach ([$this->priceOutsideRange($ad, $category), $this->burst($ad), $this->earlierRemoval($ad), $this->newSeller($ad, $category), $this->photoReused($ad)] as $signal) {
            if ($signal !== null) {
                $signals[] = $signal;
            }
        }

        return $signals;
    }

    /**
     * The ad's risk score: each rule that fired counts once, up to 100.
     *
     * @param  list<RiskSignal>  $signals
     */
    public static function score(array $signals): int
    {
        $weights = [];
        foreach ($signals as $signal) {
            $weights[$signal->rule->value] = max($weights[$signal->rule->value] ?? 0, $signal->weight);
        }

        return min(100, array_sum($weights));
    }

    /**
     * Where the ad waits: the first queue in the order of work that a signal asks for; standard when none fired.
     *
     * @param  list<RiskSignal>  $signals
     */
    public static function queue(array $signals): ReviewQueue
    {
        $queue = ReviewQueue::Standard;
        foreach ($signals as $signal) {
            $asked = ReviewQueue::tryFrom((string) config("risk.rules.{$signal->rule->value}.queue")) ?? ReviewQueue::HighRisk;
            if (ReviewQueue::rank($asked) < ReviewQueue::rank($queue)) {
                $queue = $asked;
            }
        }

        return $queue;
    }

    /**
     * Screening terms, contact details and links in the title and the description.
     *
     * @return list<RiskSignal>
     */
    private function inText(SubmittedAd $ad): array
    {
        $signals = [];
        $terms = self::on(RiskRule::ScreeningTerm) ? $this->terms->active() : [];

        foreach (['title' => $ad->title, 'description' => $ad->description] as $field => $text) {
            foreach (TextScreen::terms($text, $terms) as $found) {
                $signals[] = self::signal(RiskRule::ScreeningTerm, $found['term']->ruleCode, ['field' => $field, 'term' => $found['term']->term, 'match' => $found['match']]);
            }
            $found = [
                RiskRule::ContactInText->value => self::on(RiskRule::ContactInText) ? ContactDetails::firstContact($text) : null,
                RiskRule::LinkInText->value => self::on(RiskRule::LinkInText) ? ContactDetails::firstLink($text) : null,
            ];
            foreach (array_filter($found) as $rule => $match) {
                $signals[] = self::signal(RiskRule::from($rule), 'C06', ['field' => $field, 'match' => Text::truncate($match, self::MATCH_LENGTH)]);
            }
        }

        return $signals;
    }

    private function priceOutsideRange(SubmittedAd $ad, ?PostingRules $category): ?RiskSignal
    {
        if (! self::on(RiskRule::PriceOutsideRange) || $ad->priceMinor === null || $category === null) {
            return null;
        }
        $below = $category->priceMinMinor !== null && $ad->priceMinor < $category->priceMinMinor;
        $above = $category->priceMaxMinor !== null && $ad->priceMinor > $category->priceMaxMinor;
        if (! $below && ! $above) {
            return null;
        }

        return self::signal(RiskRule::PriceOutsideRange, 'C05', [
            'price_minor' => $ad->priceMinor,
            'min_minor' => $category->priceMinMinor,
            'max_minor' => $category->priceMaxMinor,
            'currency' => $ad->currency,
        ]);
    }

    private function burst(SubmittedAd $ad): ?RiskSignal
    {
        $ads = max(2, (int) config('risk.burst.ads', 5));
        $minutes = max(1, (int) config('risk.burst.minutes', 10));
        if (! self::on(RiskRule::Burst)) {
            return null;
        }
        $count = $this->ads->newAdsSince($ad->sellerId, $ad->sentAt->subMinutes($minutes));

        return $count >= $ads ? self::signal(RiskRule::Burst, null, ['count' => $count, 'minutes' => $minutes]) : null;
    }

    private function earlierRemoval(SubmittedAd $ad): ?RiskSignal
    {
        $days = max(1, (int) config('risk.earlier_removal.days', 180));
        if (! self::on(RiskRule::EarlierRemoval)) {
            return null;
        }
        $count = $this->ads->removedSince($ad->sellerId, $ad->sentAt->subDays($days), $ad->listingId);

        return $count > 0 ? self::signal(RiskRule::EarlierRemoval, null, ['count' => $count, 'days' => $days]) : null;
    }

    private function newSeller(SubmittedAd $ad, ?PostingRules $category): ?RiskSignal
    {
        if (! self::on(RiskRule::NewSeller) || $category === null || ! self::watched($category->key)) {
            return null;
        }
        $since = $this->members->find($ad->sellerId)?->memberSince;
        $days = $since === null ? null : max(0, (int) $since->diffInDays($ad->sentAt));
        if ($days === null || $days < (int) config('risk.new_seller.account_days', 14)) {
            return self::signal(RiskRule::NewSeller, null, ['reason' => 'new_account', 'days' => $days]);
        }
        if (! $this->ads->publishedBefore($ad->sellerId, $ad->listingId)) {
            return self::signal(RiskRule::NewSeller, null, ['reason' => 'first_ad', 'days' => $days]);
        }

        return null;
    }

    private function photoReused(SubmittedAd $ad): ?RiskSignal
    {
        $days = max(1, (int) config('risk.photo_reused.days', 365));
        if (! self::on(RiskRule::PhotoReused)) {
            return null;
        }
        $found = $this->ads->photosOnOtherAccounts($ad->listingId, $ad->sellerId, $ad->sentAt->subDays($days), max(1, (int) config('risk.photo_reused.max_photos', 50_000)));

        return $found === null ? null : self::signal(RiskRule::PhotoReused, 'C04', [
            'photos' => $found->photos,
            'ads' => $found->ads,
            'accounts' => $found->accounts,
            'removed' => $found->removed,
            'examples' => implode(',', $found->examples),
            'days' => $days,
        ]);
    }

    /** Whether a category is one where new sellers are read first: a listed top category or one under it. */
    private static function watched(string $categoryKey): bool
    {
        foreach ((array) config('risk.new_seller.categories', []) as $top) {
            $top = (string) $top;
            if ($categoryKey === $top || str_starts_with($categoryKey, "{$top}.")) {
                return true;
            }
        }

        return false;
    }

    private static function on(RiskRule $rule): bool
    {
        return (bool) config("risk.rules.{$rule->value}.enabled", true);
    }

    /**
     * @param  array<string, string|int|null>  $detail
     */
    private static function signal(RiskRule $rule, ?string $ruleCode, array $detail): RiskSignal
    {
        return new RiskSignal($rule, $ruleCode, max(0, (int) config("risk.rules.{$rule->value}.weight", 0)), $detail);
    }
}
