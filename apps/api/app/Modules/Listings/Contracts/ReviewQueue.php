<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * The moderation queues an ad can wait in, in the order staff work them (MODERATION.md §2):
 * ads held by the risk rules or a screening term, then first ads of new sellers, then the rest.
 * The risk rules (Trust, K-2-17) choose the queue each time an ad is sent for review.
 */
enum ReviewQueue: string
{
    case HighRisk = 'high_risk';
    case NewSeller = 'new_seller';
    case Standard = 'standard';

    /** Its place in the order of work: 0 first. An ad not looked at yet counts as high risk. */
    public static function rank(?self $queue): int
    {
        return match ($queue) {
            null, self::HighRisk => 0,
            self::NewSeller => 1,
            self::Standard => 2,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $q): string => $q->value, self::cases());
    }
}
