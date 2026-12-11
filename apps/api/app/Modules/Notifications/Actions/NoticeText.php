<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Shared\I18n\Locale;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Time\LocalTime;
use Carbon\CarbonImmutable;

/**
 * A notice written out in one language (K-2-22): its title, what happened and what to do, and the
 * website page it points to. Written when read, so a member who changes language reads every
 * notice in the new one; dates are in the market's time zone, rules by their title.
 *
 * `data`: listing (the ad's public id), title (the ad's), code (a rule), date (ISO 8601), days;
 * for a message, conversation (its public id) and name (the sender's, null when they gave none);
 * for a report, reference (the report's public id) and the conversation, listing or member reported;
 * for a saved search's digest, title (the search in words), count (new ads) and path (its page);
 * for a boost (K-6-08), order (its public id), title (the ad's), date, and amount and currency.
 */
final readonly class NoticeText
{
    public function __construct(
        private RuleCodes $rules,
        private Markets $markets,
    ) {}

    /**
     * @param  array<string, string|int|null>  $data
     * @return array{title: string, text: string, path: string}
     */
    public function of(NoticeType $type, array $data, Locale $locale): array
    {
        $date = $this->date($data, $locale);
        $code = isset($data['code']) ? (string) $data['code'] : '';
        $params = [
            // A plan's notice names the plan, in the reader's language (K-6-09).
            'title' => isset($data['plan']) && in_array($data['plan'], ['free', 'plus', 'pro'], true)
                ? (string) __("notifications::inbox.plans.{$data['plan']}", [], $locale->value)
                : (string) ($data['title'] ?? ''),
            'code' => $code,
            'rule' => $code === '' ? '' : ($this->rules->find($code)?->title($locale) ?? $code),
            'date' => (string) $date,
            'days' => (int) ($data['days'] ?? config('moderation.appeal_days', 14)),
            'name' => isset($data['name']) && $data['name'] !== '' ? (string) $data['name'] : (string) __('notifications::inbox.someone', [], $locale->value),
            'reference' => (string) ($data['reference'] ?? ''),
            'count' => (int) ($data['count'] ?? 0),
            // What a boost's refund gave back (K-6-08), in the reader's language: "Rs. 1,500", "රු. 1,500".
            'amount' => isset($data['amount']) ? MoneyFormatter::format(Money::ofMinor((int) $data['amount'], (string) ($data['currency'] ?? 'LKR')), $locale) : '',
        ];
        // A suspension until lifted has no date, and a free boost given back no amount: their own sentences.
        $text = match (true) {
            $type === NoticeType::AccountSuspended && $date === null => 'text_open',
            $type === NoticeType::BoostRefunded && (int) ($data['amount'] ?? 0) === 0 => 'text_credit',
            default => 'text',
        };

        return [
            'title' => (string) __("notifications::inbox.{$type->value}.title", $params, $locale->value),
            // A digest says one ad or how many (K-4-12).
            'text' => $type === NoticeType::SearchAlert
                ? trans_choice("notifications::inbox.{$type->value}.{$text}", $params['count'], $params, $locale->value)
                : (string) __("notifications::inbox.{$type->value}.{$text}", $params, $locale->value),
            'path' => self::path($type, $data),
        ];
    }

    /**
     * The notice's date in the market's time zone and this language ("5 Dec 2026"), or null.
     *
     * @param  array<string, string|int|null>  $data
     */
    public function date(array $data, Locale $locale): ?string
    {
        return isset($data['date']) && is_string($data['date'])
            ? LocalTime::date(CarbonImmutable::parse($data['date']), $locale, $this->markets->default()->timezone)
            : null;
    }

    /**
     * The website page the notice points to, without the language (`/account/ads/{id}`). A report's
     * notices point to what was reported: the conversation, or the ad's page (`/ad/{id}` finds it).
     *
     * @param  array<string, string|int|null>  $data
     */
    public static function path(NoticeType $type, array $data): string
    {
        return match (true) {
            $type === NoticeType::PostingBlocked, $type === NoticeType::AdsPaused, $type === NoticeType::AdsBack, $type === NoticeType::CreditsGiven => '/account/ads',
            $type === NoticeType::DataExportReady => '/account/data',
            str_starts_with($type->value, 'boost_') && isset($data['order']) => '/account/orders/'.$data['order'],
            str_starts_with($type->value, 'business_') => '/account/business',
            $type === NoticeType::MessageReceived && isset($data['conversation']) => '/messages/'.$data['conversation'],
            $type === NoticeType::MessageReceived => '/messages',
            // A saved search's results page, as the website gave it (K-4-12).
            $type === NoticeType::SearchAlert && isset($data['path']) && str_starts_with((string) $data['path'], '/ads') => (string) $data['path'],
            $type === NoticeType::SearchAlert => '/search/saved',
            str_starts_with($type->value, 'report_') && isset($data['conversation']) && $data['conversation'] !== '' => '/messages/'.$data['conversation'],
            str_starts_with($type->value, 'report_') && isset($data['listing']) && $data['listing'] !== '' => '/ad/'.$data['listing'],
            str_starts_with($type->value, 'report_') && isset($data['member']) && $data['member'] !== '' => '/seller/'.$data['member'],
            str_starts_with($type->value, 'report_') => '/notifications',
            $type->group() === 'ads' && isset($data['listing']) => '/account/ads/'.$data['listing'],
            default => '/account',
        };
    }
}
