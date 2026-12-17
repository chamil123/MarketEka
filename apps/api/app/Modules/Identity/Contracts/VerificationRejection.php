<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;

/**
 * Why staff did not verify a business (K-5-01) [A]. The member sees the reason and what to do,
 * in their language (identity::verification.reasons), and may send new papers.
 */
enum VerificationRejection: string
{
    // The photo cannot be read: blurred, dark, cut off.
    case Unreadable = 'unreadable';
    // The name or number on the paper is not the one given.
    case Mismatch = 'mismatch';
    // Not one of the papers accepted.
    case NotAccepted = 'not_accepted';
    // The certificate or licence has expired.
    case Expired = 'expired';
    // Pages or sides are missing.
    case Incomplete = 'incomplete';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $reason): string => $reason->value, self::cases());
    }

    /** The reason, as the member and staff read it: "The photo cannot be read". */
    public function label(?Locale $locale = null): string
    {
        return (string) __("identity::verification.reasons.{$this->value}.label", [], ($locale ?? Locale::current())->value);
    }

    /** What the member can do about it; worded for an identity check (K-5-10) where that differs. */
    public function help(?Locale $locale = null, string $type = Verifications::BUSINESS): string
    {
        $lang = ($locale ?? Locale::current())->value;
        $own = "identity::verification.reasons.{$this->value}.help_{$type}";

        return (string) (trans()->has($own, $lang, false) ? __($own, [], $lang) : __("identity::verification.reasons.{$this->value}.help", [], $lang));
    }
}
