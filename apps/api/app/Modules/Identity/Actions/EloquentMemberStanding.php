<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberStanding;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Applies what Trust's sanctions decided. The sanction itself (who, why, until when) is Trust's
 * record and its audit entry; here only the account changes.
 */
final class EloquentMemberStanding implements MemberStanding
{
    public function __construct(
        private readonly MemberSessions $sessions,
        private readonly AuditLog $audit,
        private readonly RemoveSignInMethods $remove,
    ) {}

    public function setStatus(int $memberId, MemberStatus $status): void
    {
        if ($status === MemberStatus::Deleted) {
            throw new InvalidArgumentException('Closing an account is the member\'s own act (K-4-18).');
        }
        $user = self::user($memberId);
        if ($user->status === $status) {
            return;
        }
        $user->forceFill(['status' => $status])->save();
        if ($status !== MemberStatus::Active) {
            $this->sessions->endAll($user);
        }
    }

    public function blockPosting(int $memberId, ?CarbonImmutable $until): void
    {
        self::user($memberId)->forceFill(['posting_blocked_until' => $until])->save();
    }

    public function endSessions(int $memberId, int $staffId, string $reason): int
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('identity::errors.reason_required')]);
        }
        $user = self::user($memberId);
        $count = $this->sessions->endAll($user);
        $this->audit->record('identity.member.sessions_ended', 'user', $user->id, after: ['count' => $count], reason: $reason, actor: Actor::staff($staffId));

        return $count;
    }

    public function releasePhone(int $memberId, string $phone, int $staffId, string $reason): void
    {
        $this->remove->releasePhone($memberId, $phone, $staffId, $reason);
    }

    /** @throws ApiException not_found */
    private static function user(int $memberId): User
    {
        return User::query()->find($memberId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }
}
