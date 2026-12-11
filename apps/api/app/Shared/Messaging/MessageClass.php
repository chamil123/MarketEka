<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

/**
 * Transactional and marketing messages are separate classes (BR10, 10 §12): a marketing message
 * needs the person's recorded consent, read at the moment of sending.
 */
enum MessageClass: string
{
    case Transactional = 'transactional';
    case Marketing = 'marketing';
}
