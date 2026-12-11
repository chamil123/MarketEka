<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

use App\Shared\I18n\Locale;

/**
 * One message to send now through one channel. The text comes from the template
 * (notifications::messages.<template>) in the given language, with the parameters filled in.
 */
final readonly class OutboundMessage
{
    /**
     * @param  string  $destination  an E.164 number (+94771234567), an email address, or a push subscription's id
     * @param  array<string, string|int>  $params  placeholders of the template (`code` for an OTP)
     */
    public function __construct(
        public Channel $channel,
        public string $destination,
        public string $template,
        public array $params,
        public Locale $locale,
        public MessageClass $class = MessageClass::Transactional,
        public ?int $userId = null,
    ) {}
}
