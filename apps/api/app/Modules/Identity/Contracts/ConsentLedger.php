<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Messaging\Channel;

/**
 * What a member has agreed to, read at the moment it matters (BR10: marketing consent is read at
 * send time, never cached). The current state of a purpose is the newest row of the append-only
 * ledger; no row means no.
 */
interface ConsentLedger
{
    public function granted(int $userId, ConsentPurpose $purpose): bool;

    /** May this member be sent marketing on this channel? */
    public function marketingAllowed(int $userId, Channel $channel): bool;

    /** Has the member accepted the current published version of every document? */
    public function acceptedCurrentDocuments(int $userId): bool;
}
