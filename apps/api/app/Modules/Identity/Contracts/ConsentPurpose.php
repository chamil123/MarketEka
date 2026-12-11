<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Messaging\Channel;

/**
 * What a consent is for (11 §3 consents, 06 §9):
 *   - terms and privacy: acceptance of a version of the terms of use or the privacy notice;
 *   - age_18: the member's declaration that they are 18 or older (06 §9 item 11);
 *   - marketing_*: permission for marketing messages, one per channel, off by default (BR10).
 */
enum ConsentPurpose: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Age = 'age_18';
    case MarketingSms = 'marketing_sms';
    case MarketingWhatsApp = 'marketing_whatsapp';
    case MarketingEmail = 'marketing_email';
    // Offers by web push (K-4-13), which the member can turn on since K-4-14.
    case MarketingPush = 'marketing_push';

    /** The marketing permission for a channel. */
    public static function marketing(Channel $channel): self
    {
        return match ($channel) {
            Channel::Sms => self::MarketingSms,
            Channel::WhatsApp => self::MarketingWhatsApp,
            Channel::Email => self::MarketingEmail,
            Channel::Push => self::MarketingPush,
        };
    }

    public function isMarketing(): bool
    {
        return in_array($this, [self::MarketingSms, self::MarketingWhatsApp, self::MarketingEmail, self::MarketingPush], true);
    }
}
