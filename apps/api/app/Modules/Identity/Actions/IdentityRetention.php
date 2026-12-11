<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Models\UserVerification;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Accounts' periods (K-4-19; 11 §3).
 *
 * - otp_challenges: one-time codes, 30 days after they were sent (abuse analysis, SMS costs).
 * - member_sessions: a signed-in device, 90 days after its last activity.
 * - app_tokens: an app's token, 90 days after it was last used.
 * - banned_numbers: a banned account's numbers, as keyed hashes, until their time is up (5 years
 *   from the erasure, set when they are written).
 * - verification_documents: the photos of a business's papers, 30 days after staff decided
 *   (K-5-01). The row keeps the outcome, the kind of paper and the number's last four characters.
 *
 * A member a legal hold keeps loses none of their signed-in devices while it lasts (K-4-20).
 */
final readonly class IdentityRetention implements RetentionTask
{
    public function __construct(
        private Holds $holds,
        private VerificationFiles $files,
    ) {}

    public function rules(): array
    {
        return [
            'otp_challenges' => static fn (): int => Retention::delete(OtpChallenge::query()->where('created_at', '<', Retention::before('otp_challenges'))),
            'member_sessions' => fn (): int => Retention::delete(MemberSession::query()->where('last_active_at', '<', Retention::before('member_sessions'))->whereNotIn('user_id', $this->holds->members())),
            'app_tokens' => static fn (): int => Retention::delete(self::idleTokens()),
            'banned_numbers' => static fn (): int => Retention::delete(BlockedNumber::query()->where('until', '<=', now())),
            'verification_documents' => fn (): int => $this->deleteDecidedPapers(),
        ];
    }

    /** Empties the photos of verifications decided before the period; returns how many. */
    private function deleteDecidedPapers(): int
    {
        $count = 0;
        UserVerification::query()
            ->whereNull('documents_deleted_at')
            ->whereNotNull('reviewed_at')
            ->where('reviewed_at', '<', Retention::before('verification_documents'))
            ->whereNotIn('user_id', $this->holds->members())
            ->chunkById(200, function ($verifications) use (&$count): void {
                foreach ($verifications as $verification) {
                    $this->files->deleteAll($verification);
                    $verification->forceFill(['documents' => [], 'documents_deleted_at' => now()])->save();
                    $count++;
                }
            });

        return $count;
    }

    /** @return Builder<PersonalAccessToken> */
    private static function idleTokens(): Builder
    {
        $before = Retention::before('app_tokens');

        return PersonalAccessToken::query()->where(static fn (Builder $query) => $query->where('last_used_at', '<', $before)
            ->orWhere(static fn (Builder $unused) => $unused->whereNull('last_used_at')->where('created_at', '<', $before)));
    }
}
