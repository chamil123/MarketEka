<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberFacts;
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
 * At most four queries whatever the number of members: their accounts, their numbers, their
 * replies, and the businesses staff verified (K-5-01).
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
        $members = User::query()->whereIn('id', $ids)->get(['id', 'created_at']);
        $verified = array_flip(UserPhone::query()->whereIn('user_id', $ids)->whereNull('released_at')->whereNotNull('verified_at')->distinct()->pluck('user_id')->all());
        // Shown once a member has enough conversations for it to mean something, and while the flag is on (05 §C).
        $replies = $this->features->enabled('reply_facts')
            ? MemberReplyStat::query()->whereIn('user_id', $ids)->where('conversations', '>=', max(1, (int) config('members.replies.min_conversations')))->get()->keyBy('user_id')
            : collect();
        // The badge shows while business accounts are offered (K-5-01).
        $businesses = $this->features->enabled('business_accounts')
            ? UserVerification::query()->whereIn('user_id', $ids)->where('type', UserVerification::BUSINESS)
                ->where('status', VerificationStatus::Approved->value)
                ->where(static fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderBy('id')->pluck('subject_name', 'user_id')
            : collect();

        $facts = [];
        foreach ($members as $member) {
            $stat = $replies->get($member->id);
            $facts[$member->id] = new MemberFacts(
                $member->id,
                isset($verified[$member->id]),
                $member->created_at,
                $stat instanceof MemberReplyStat ? new ReplyFacts($stat->conversations, $stat->replied, $stat->typical_seconds) : null,
                $businesses->has($member->id) ? (string) $businesses->get($member->id) : null,
            );
        }

        return $facts;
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
