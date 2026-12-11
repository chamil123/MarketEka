<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\I18n\Locale;

/**
 * Why a member reports (TRS-01), in words a member chooses from, each pointing to the published
 * rules (data/policy) a moderator weighs it against. The scams of the police warnings come first
 * (06 §11): an advance asked for, a fake payment proof, a request for a code. "Something else"
 * asks for the member's own words.
 *
 * A conversation (K-4-07), an ad (K-4-08) and a member (K-2-13) each have their own list, and a
 * reason they share may read differently on each ("Asked me to pay…" in chat, "Asks for
 * payment…" on an ad).
 */
enum ReportReason: string
{
    case AdvancePayment = 'advance_payment';
    case FakePayment = 'fake_payment';
    case CodeRequest = 'code_request';
    case Impersonation = 'impersonation';
    case Scam = 'scam';
    case Harassment = 'harassment';
    case Spam = 'spam';
    // Ads (K-4-08)
    case Prohibited = 'prohibited';
    case StolenOrFake = 'stolen_or_fake';
    case WrongDetails = 'wrong_details';
    case Duplicate = 'duplicate';
    case Offensive = 'offensive';
    case Other = 'other';

    /**
     * The reasons a member chooses from, for what they report, in this order.
     *
     * @return list<self>
     */
    public static function for(ReportTarget $target): array
    {
        return match ($target) {
            ReportTarget::Conversation => [
                self::AdvancePayment, self::FakePayment, self::CodeRequest, self::Impersonation,
                self::Scam, self::Harassment, self::Spam, self::Other,
            ],
            ReportTarget::Ad => [
                self::AdvancePayment, self::Scam, self::Prohibited, self::StolenOrFake,
                self::Impersonation, self::WrongDetails, self::Duplicate, self::Offensive, self::Other,
            ],
            ReportTarget::Member => [self::Scam, self::Impersonation, self::Harassment, self::Spam, self::Other],
        };
    }

    /** What the member reads, in their language, for what they report. */
    public function label(Locale $locale, ReportTarget $target = ReportTarget::Conversation): string
    {
        $list = match ($target) {
            ReportTarget::Conversation => 'reasons',
            ReportTarget::Ad => 'ad_reasons',
            ReportTarget::Member => 'member_reasons',
        };

        return (string) __("trust::reports.{$list}.{$this->value}", [], $locale->value);
    }

    /** The member must say more in their own words. */
    public function needsDetails(): bool
    {
        return $this === self::Other;
    }

    /**
     * Read first (data/policy MODERATION.md §2 "Reports, severe"): scams in progress, threats,
     * and what may not be sold. The rest wait in "Other reports".
     */
    public function severe(): bool
    {
        return in_array($this, [
            self::AdvancePayment, self::FakePayment, self::CodeRequest, self::Impersonation,
            self::Scam, self::Harassment, self::Prohibited, self::StolenOrFake,
        ], true);
    }

    /**
     * The published rules (Catalogue's rule codes) a moderator weighs the report against.
     *
     * @return list<string>
     */
    public function ruleCodes(): array
    {
        return match ($this) {
            self::AdvancePayment => ['F02', 'F01'],
            self::FakePayment => ['F05'],
            self::CodeRequest => ['F04'],
            self::Impersonation => ['F03'],
            self::Scam => ['F01'],
            self::Harassment => ['A01'],
            self::Spam => ['A04'],
            self::Prohibited => ['P01', 'P02', 'P03', 'P04', 'P08', 'P09', 'P10', 'P11', 'P12', 'P13', 'P14', 'P99'],
            self::StolenOrFake => ['P05', 'P06'],
            self::WrongDetails => ['C01', 'C02', 'C03', 'C04', 'C05', 'C09'],
            self::Duplicate => ['D01', 'D02', 'D03'],
            self::Offensive => ['C08', 'P07'],
            self::Other => [],
        };
    }

    /**
     * The values of the severe reasons, for a query.
     *
     * @return list<string>
     */
    public static function severeValues(): array
    {
        return array_values(array_map(static fn (self $reason): string => $reason->value, array_filter(self::cases(), static fn (self $reason): bool => $reason->severe())));
    }
}
