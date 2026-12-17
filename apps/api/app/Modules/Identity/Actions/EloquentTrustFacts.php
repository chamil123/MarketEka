<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberFacts;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\ReplyFacts;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\MemberReplyStat;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Identity\Models\UserVerification;
use App\Shared\Features\Features;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * At most six queries whatever the number of members: their accounts, their numbers, their
 * replies, the businesses staff verified (K-5-01), and those whose teams they work for (K-5-02).
 */
final class EloquentTrustFacts implements TrustFacts
{
    public function __construct(private readonly Features $features) {}

    public function of(array $memberIds): array
    {
        $ids = array_values(array_unique($memberIds));
        if ($ids === []) {
            return [];
        }
        $members = User::query()->whereIn('id', $ids)->get(['id', 'public_id', 'created_at', 'business_id']);
        $verified = array_flip(UserPhone::query()->whereIn('user_id', $ids)->whereNull('released_at')->whereNotNull('verified_at')->distinct()->pluck('user_id')->all());
        // Shown once a member has enough conversations for it to mean something, and while the flag is on (05 §C).
        $replies = $this->features->enabled('reply_facts')
            ? MemberReplyStat::query()->whereIn('user_id', $ids)->where('conversations', '>=', max(1, (int) config('members.replies.min_conversations')))->get()->keyBy('user_id')
            : collect();
        // The badge shows while business accounts are offered (K-5-01): the member's own business,
        // or the one whose team they work for (K-5-02), while its owner's account is active.
        $own = [];
        $teams = [];
        if ($this->features->enabled('business_accounts')) {
            $own = self::approved()->whereIn('user_id', $ids)->orderBy('id')->pluck('subject_name', 'user_id')->all();
            $businesses = $members->pluck('business_id')->filter()->unique()->values()->all();
            if ($businesses !== []) {
                foreach (self::approved()->join('users', 'users.id', '=', 'user_verifications.user_id')
                    ->where('users.status', MemberStatus::Active->value)
                    ->whereIn('user_verifications.business_id', $businesses)->orderBy('user_verifications.id')
                    ->get(['user_verifications.business_id', 'user_verifications.subject_name', 'users.public_id']) as $row) {
                    $teams[(int) $row->business_id] = ['name' => (string) $row->subject_name, 'shop' => (string) $row->getAttribute('public_id')];
                }
            }
        }

        // "ID checked" (K-5-10): the member's latest identity check is approved, while the flag is on.
        $checked = [];
        if ($this->features->enabled('identity_verification')) {
            $checked = array_flip(UserVerification::query()->where('type', UserVerification::IDENTITY)->whereIn('user_id', $ids)
                ->where('status', VerificationStatus::Approved->value)
                ->where(static fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->distinct()->pluck('user_id')->all());
        }

        $facts = [];
        foreach ($members as $member) {
            $stat = $replies->get($member->id);
            $business = match (true) {
                isset($own[$member->id]) => ['name' => (string) $own[$member->id], 'shop' => $member->public_id],
                $member->business_id !== null => $teams[$member->business_id] ?? null,
                default => null,
            };
            $facts[$member->id] = new MemberFacts(
                $member->id,
                isset($verified[$member->id]),
                $member->created_at,
                $stat instanceof MemberReplyStat ? new ReplyFacts($stat->conversations, $stat->replied, $stat->typical_seconds) : null,
                $business['name'] ?? null,
                $business['shop'] ?? null,
                isset($checked[$member->id]),
            );
        }

        return $facts;
    }

    /**
     * Business verifications staff approved that have not run out.
     *
     * @return Builder<UserVerification>
     */
    private static function approved(): Builder
    {
        return UserVerification::query()->where('user_verifications.type', UserVerification::BUSINESS)
            ->where('user_verifications.status', VerificationStatus::Approved->value)
            ->where(static fn (Builder $query) => $query->whereNull('user_verifications.expires_at')->orWhere('user_verifications.expires_at', '>', now()));
    }

    public function recordReplies(array $replies): void
    {
        $now = now();
        $rows = [];
        foreach ($replies as $memberId => $facts) {
            $rows[] = ['user_id' => $memberId, 'conversations' => $facts->conversations, 'replied' => $facts->replied, 'typical_seconds' => $facts->typicalSeconds, 'computed_at' => $now];
        }

        DB::transaction(static function () use ($rows): void {
            MemberReplyStat::query()->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                MemberReplyStat::query()->insert($chunk);
            }
        });
    }
}
