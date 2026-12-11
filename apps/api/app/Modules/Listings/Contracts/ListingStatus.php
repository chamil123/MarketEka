<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\Audit\ActorType;

/**
 * The life of an ad (11 §5, 08 §7.2): draft, then review, then live until it is sold, expires
 * or is removed. Who may make each move:
 *
 *   seller  draft → pending_review (submit) · returned → pending_review (fix and resubmit)
 *           live, paused → pending_review (an edit of the text, photos or fields, K-2-14)
 *           live → paused, paused → live · live, paused → sold · expired → live (renew, free, BR3)
 *   staff   pending_review → live (approve) · pending_review → returned (with a rule, BR7)
 *           anything not yet sold or removed → removed (with a rule, BR7)
 *   system  live, paused → expired · pending_review → live (approved by the risk rules, K-2-17)
 *   staff, reinstating only: returned, removed → live (an appeal or a second look, K-2-19)
 *
 * Staff never change what an ad says (BR6): no move here edits content.
 */
enum ListingStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Live = 'live';
    case Returned = 'returned';
    case Paused = 'paused';
    case Sold = 'sold';
    case Expired = 'expired';
    case Removed = 'removed';

    /** @var array<string, array<string, list<string>>> actor type => from => to */
    private const array MOVES = [
        'user' => [
            'draft' => ['pending_review'],
            'returned' => ['pending_review'],
            'live' => ['paused', 'sold', 'pending_review'],
            'paused' => ['live', 'sold', 'pending_review'],
            'expired' => ['live'],
        ],
        'staff' => [
            'draft' => ['removed'],
            'pending_review' => ['live', 'returned', 'removed'],
            'returned' => ['removed'],
            'live' => ['removed'],
            'paused' => ['removed'],
            'expired' => ['removed'],
        ],
        'system' => [
            'pending_review' => ['live'],
            'live' => ['expired'],
            'paused' => ['expired'],
        ],
    ];

    /** May this kind of actor move an ad from this status to that one? */
    public function canMoveTo(self $to, ActorType $actor): bool
    {
        return in_array($to->value, self::MOVES[$actor->value][$this->value] ?? [], true);
    }

    /** Statuses that need a published rule and a reason when staff choose them (BR7). */
    public function needsRule(): bool
    {
        return $this === self::Returned || $this === self::Removed;
    }

    /** Shown to buyers and in search. */
    public function isPublic(): bool
    {
        return $this === self::Live;
    }

    /** Counts towards a free-ad limit: on the site, or on its way there (07 §6). */
    public function countsTowardsLimit(): bool
    {
        return in_array($this, [self::PendingReview, self::Live, self::Paused], true);
    }

    /** Nothing more can happen to it, except a removed ad reinstated on appeal (K-2-19). */
    public function isFinal(): bool
    {
        return $this === self::Sold || $this === self::Removed;
    }

    /** A staff decision that an appeal or a second look may undo: the ad goes live (K-2-19). */
    public function canBeReinstated(): bool
    {
        return $this === self::Returned || $this === self::Removed;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
