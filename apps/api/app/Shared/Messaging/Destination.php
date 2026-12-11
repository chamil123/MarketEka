<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

/**
 * A phone number or email kept only as a keyed hash, for logs and limits that must group by
 * destination without storing it (outbound_messages, otp_challenges).
 */
final class Destination
{
    public static function hash(string $destination): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($destination)), (string) config('app.key'));
    }
}
