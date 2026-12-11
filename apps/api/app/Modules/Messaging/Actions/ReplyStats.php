<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Identity\Contracts\ReplyFacts;
use App\Modules\Messaging\Models\Conversation;

/**
 * How each seller answers the buyers who write to them (K-4-09, TRS-05; config/members.php
 * `replies`): the conversations started in the last `days` days, each given `settle_hours` to be
 * answered; how many the seller answered; and the median time to their first answer. A blocked
 * conversation does not count: blocking is how a member stops spam, not a reply they owe.
 */
final class ReplyStats
{
    /** @return array<int, ReplyFacts> by seller id */
    public function compute(): array
    {
        $from = now()->subDays(max(1, (int) config('members.replies.days')));
        $to = now()->subHours(max(0, (int) config('members.replies.settle_hours')));

        /** @var array<int, array{0: int, 1: list<int>}> $sellers seller id => [conversations, seconds to each first answer] */
        $sellers = [];
        $conversations = Conversation::query()->whereBetween('created_at', [$from, $to])->where('status', '!=', Conversation::BLOCKED)
            ->select(['id', 'seller_id', 'created_at', 'first_reply_at'])->lazyById(1000);
        foreach ($conversations as $conversation) {
            $sellers[$conversation->seller_id] ??= [0, []];
            $sellers[$conversation->seller_id][0]++;
            if ($conversation->first_reply_at !== null) {
                $sellers[$conversation->seller_id][1][] = max(0, (int) $conversation->created_at->diffInSeconds($conversation->first_reply_at));
            }
        }

        $facts = [];
        foreach ($sellers as $sellerId => [$count, $seconds]) {
            $facts[$sellerId] = new ReplyFacts($count, count($seconds), self::median($seconds));
        }

        return $facts;
    }

    /** @param list<int> $values */
    private static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : intdiv($values[$middle - 1] + $values[$middle], 2);
    }
}
