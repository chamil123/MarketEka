<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

/**
 * Ways a message reaches a person (10 §12). In-app notices are the notification centre's own
 * (K-2-22); web push arrived with K-4-13.
 */
enum Channel: string
{
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
    case Email = 'email';
    // A browser's notification, through its push service (K-4-13). The destination is the push
    // subscription's id; the text is the notice's title, text and the page it opens.
    case Push = 'push';

    /**
     * We never send links by chat or SMS (BR11): a link there is how scams reach people. Email may
     * carry one; a push opens only a page of our own website, which the Notifier checks.
     */
    public function refusesLinks(): bool
    {
        return $this === self::WhatsApp || $this === self::Sms;
    }
}
