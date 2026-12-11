<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/** Who sees a chat warning under the message that set it off (K-4-05). */
enum ChatWarningAudience: string
{
    /** Everyone in the conversation. */
    case Both = 'both';

    /** The conversation's buyer, whoever wrote the message: the one who would pay. */
    case Buyer = 'buyer';

    /** The conversation's seller, whoever wrote it: the one who would hand over the item. */
    case Seller = 'seller';

    /** The other side of whoever wrote it. */
    case Recipient = 'recipient';
}
