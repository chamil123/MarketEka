<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/**
 * How a buyer got in touch about a business's ad (K-5-04, BIZ-05): a chat, the number shown, or
 * WhatsApp opened. One lead keeps every way, each with its first and last time.
 */
enum LeadSource: string
{
    case Chat = 'chat';
    case Phone = 'phone';
    case WhatsApp = 'whatsapp';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $source): string => $source->value, self::cases());
    }

    /** The lead's column of the first time (`chat_first_at`). */
    public function firstColumn(): string
    {
        return $this->value.'_first_at';
    }

    /** The lead's column of the last time (`chat_last_at`). */
    public function lastColumn(): string
    {
        return $this->value.'_last_at';
    }
}
