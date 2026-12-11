<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Broadcasting;

use App\Modules\Identity\Contracts\Members;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A member's private chat channel, chat.{public id} (K-4-01 part 2): only that member may listen.
 * The website asks to join through POST /api/v1/broadcasting/auth with its session.
 */
final readonly class ChatChannel
{
    public const string PATTERN = 'chat.{member}';

    public function __construct(private Members $members) {}

    public static function name(string $memberPublicId): string
    {
        return 'chat.'.$memberPublicId;
    }

    public function join(Authenticatable $user, string $member): bool
    {
        $me = $this->members->find((int) $user->getAuthIdentifier());

        return $me !== null && $me->isActive() && hash_equals($me->publicId, $member);
    }
}
