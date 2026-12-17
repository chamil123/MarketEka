<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Models\Conversation;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Blocking a member from a conversation (K-4-07, MSG-07, 09 §5.6).
 *
 * A block is between two members, not one conversation: while either has blocked the other,
 * neither writes to the other, every conversation between them is `blocked`, and no new one
 * starts. The one who blocked may unblock; their conversations open again unless the other has
 * blocked them too. The one blocked is not told so: to them the member "can no longer be
 * reached", as when an account is closed. Both sides keep what was written.
 *
 * On the seller's side of a business's conversation (K-5-04), a team member who blocks the buyer
 * blocks them for the seller, whose block it is: the seller sees it in their list and may lift it,
 * and the whole team then cannot write to the buyer [A].
 */
final class Blocks
{
    /** The member blocks the other side of the conversation. Blocking again changes nothing. */
    public function block(Conversation $conversation, int $memberId): void
    {
        $other = $conversation->otherThan($memberId);
        $memberId = $conversation->partyOf($memberId);
        $changed = DB::transaction(static function () use ($memberId, $other): array {
            DB::table('user_blocks')->insertOrIgnore(['blocker_id' => $memberId, 'blocked_id' => $other, 'created_at' => now()]);

            return self::setStatus($memberId, $other, Conversation::OPEN, Conversation::BLOCKED);
        });
        self::announce($changed, $memberId, $other);
    }

    /** The member lifts their block on the other side of the conversation (on a business's side, the seller's block). */
    public function unblock(Conversation $conversation, int $memberId): void
    {
        $this->unblockMember($conversation->partyOf($memberId), $conversation->otherThan($memberId));
    }

    /**
     * The members this member has blocked, the latest first: member id => when.
     *
     * @return array<int, string>
     */
    public static function listOf(int $memberId): array
    {
        $blocks = [];
        foreach (DB::table('user_blocks')->where('blocker_id', $memberId)->orderByDesc('created_at')->orderByDesc('blocked_id')->get(['blocked_id', 'created_at']) as $row) {
            $blocks[(int) $row->blocked_id] = (string) $row->created_at;
        }

        return $blocks;
    }

    /** The member lifts their block on another member, from their list of blocked members (K-4-07). */
    public function unblockMember(int $memberId, int $other): void
    {
        $changed = DB::transaction(static function () use ($memberId, $other): array {
            DB::table('user_blocks')->where('blocker_id', $memberId)->where('blocked_id', $other)->delete();

            // Still blocked the other way: the conversations stay as they are.
            return self::has($other, $memberId) ? [] : self::setStatus($memberId, $other, Conversation::BLOCKED, Conversation::OPEN);
        });
        self::announce($changed, $memberId, $other);
    }

    /** Whether `$blockerId` has blocked `$otherId`. */
    public static function has(int $blockerId, int $otherId): bool
    {
        return DB::table('user_blocks')->where('blocker_id', $blockerId)->where('blocked_id', $otherId)->exists();
    }

    /**
     * Of these members, the ones the member has blocked.
     *
     * @param  list<int>  $others
     * @return list<int>
     */
    public static function blockedBy(int $memberId, array $others): array
    {
        if ($others === []) {
            return [];
        }

        return DB::table('user_blocks')->where('blocker_id', $memberId)->whereIn('blocked_id', $others)
            ->pluck('blocked_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * The member may write to the other: neither has blocked the other.
     *
     * @throws ApiException blocked_by_you (409: unblock first), member_unavailable (409: the other blocked them)
     */
    public static function ensureNone(int $memberId, int $otherId): void
    {
        if (self::has($memberId, $otherId)) {
            throw new ApiException('blocked_by_you', 'messaging::errors.blocked_by_you', 409);
        }
        if (self::has($otherId, $memberId)) {
            throw new ApiException('member_unavailable', 'messaging::errors.member_unavailable', 409);
        }
    }

    /**
     * Moves the two members' conversations from one status to the other.
     *
     * @return list<string> the public ids of those that changed
     */
    private static function setStatus(int $a, int $b, string $from, string $to): array
    {
        $between = static fn (): Builder => Conversation::query()->where('status', $from)->where(static fn (Builder $q) => $q
            ->where(static fn (Builder $q) => $q->where('buyer_id', $a)->where('seller_id', $b))
            ->orWhere(static fn (Builder $q) => $q->where('buyer_id', $b)->where('seller_id', $a)));
        /** @var list<string> $ids */
        $ids = $between()->pluck('public_id')->map(static fn (mixed $id): string => (string) $id)->all();
        if ($ids !== []) {
            Conversation::query()->whereIn('public_id', $ids)->update(['status' => $to, 'updated_at' => now()]);
        }

        return $ids;
    }

    /** @param list<string> $conversations */
    private static function announce(array $conversations, int $a, int $b): void
    {
        foreach ($conversations as $id) {
            broadcast(new ConversationChanged($id, 'status', [$a, $b]));
        }
    }
}
