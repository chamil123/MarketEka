<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Models\ContactReveal;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chats' periods (K-4-19; 11 §7).
 *
 * - conversations: deleted with their messages and photos (K-5-12) 24 months after the last message (or after they
 *   began, if none came). One under an open report is held until the case closes; members are
 *   told that reported conversations can be read by moderators.
 * - contact_reveals: who saw which number, 12 months.
 *
 * A conversation a legal hold names is held too; and a member a legal hold keeps loses none of
 * their conversations, nor the record of the numbers they saw (K-4-20).
 */
final readonly class MessagingRetention implements RetentionTask
{
    public function __construct(private Holds $holds, private ChatImages $images) {}

    public function rules(): array
    {
        return [
            'conversations' => fn (): int => $this->forgetConversations(),
            'contact_reveals' => fn (): int => Retention::delete(self::oldReveals($this->holds->members())),
        ];
    }

    /**
     * @param  list<int>  $held  members a legal hold keeps
     * @return Builder<ContactReveal>
     */
    private static function oldReveals(array $held): Builder
    {
        $reveals = ContactReveal::query()->where('created_at', '<', Retention::before('contact_reveals'));
        if ($held !== []) {
            // A guest's reveal has no member: it goes on time.
            $reveals->where(static fn (Builder $query) => $query->whereNull('viewer_user_id')->orWhereNotIn('viewer_user_id', $held));
        }

        return $reveals;
    }

    private function forgetConversations(): int
    {
        $before = Retention::before('conversations');
        $held = $this->holds->members();
        $count = 0;
        Conversation::query()
            ->whereNotIn('buyer_id', $held)
            ->whereNotIn('seller_id', $held)
            ->where(static fn (Builder $query) => $query->where('last_message_at', '<', $before)
                ->orWhere(static fn (Builder $silent) => $silent->whereNull('last_message_at')->where('created_at', '<', $before)))
            ->select(['id', 'public_id'])
            ->chunkById(200, function (Collection $conversations) use (&$count): void {
                $ids = $this->holds->without(Holds::CONVERSATION, $conversations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
                if ($ids === []) {
                    return;
                }
                DB::transaction(static function () use ($ids): void {
                    Message::query()->whereIn('conversation_id', $ids)->delete();
                    Conversation::query()->whereIn('id', $ids)->delete();
                });
                // Their photos go with them (K-5-12).
                foreach ($conversations->whereIn('id', $ids) as $conversation) {
                    $this->images->deleteConversation((string) $conversation->public_id);
                }
                $count += count($ids);
            });

        return $count;
    }
}
