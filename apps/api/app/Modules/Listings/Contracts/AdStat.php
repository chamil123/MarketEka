<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * What is counted about an ad each day for its seller (K-4-16, BIZ-04; 11 §5 `listing_daily_stats`):
 * the value is its column.
 */
enum AdStat: string
{
    // The ad's page opened, once a visitor a day (Listings).
    case View = 'views';
    // The seller's number shown (Messaging, K-4-03).
    case Reveal = 'reveals';
    // WhatsApp opened from the ad (Messaging, K-4-03).
    case WhatsApp = 'whatsapp_clicks';
    // A conversation started about the ad (Messaging, K-4-01).
    case Chat = 'chats';
    // Saved with the heart, less removed (Search, K-4-11).
    case Save = 'favourites';
}
