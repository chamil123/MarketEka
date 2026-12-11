<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * What an authority asks for (K-4-20, TRS-12): data about a member, an ad taken down (under L01),
 * or records kept. Every kind holds what it names while its hold lasts.
 */
enum LegalRequestKind: string
{
    case Disclosure = 'disclosure';
    case Takedown = 'takedown';
    case Preservation = 'preservation';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }

    /** Hours to act, from when it was received (config moderation.legal_requests.answer_hours). */
    public function answerHours(): int
    {
        return max(1, (int) config("moderation.legal_requests.answer_hours.{$this->value}", 168));
    }
}
