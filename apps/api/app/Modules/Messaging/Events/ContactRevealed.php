<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A buyer saw a seller's number, or opened WhatsApp, on an ad (K-4-03). For the seller's lead
 * counts (K-4-16) and the lead inbox (K-5-04).
 */
final readonly class ContactRevealed implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public ?int $viewerUserId,
        /** phone or whatsapp */
        public string $kind,
    ) {}
}
