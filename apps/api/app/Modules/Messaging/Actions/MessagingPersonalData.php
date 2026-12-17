<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Messaging\Models\ContactReveal;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A member's conversations, the numbers they were shown and the members they blocked (K-4-18;
 * 11 §7).
 *
 * The copy holds each conversation as the member saw it, both sides' messages [A]; for a member of
 * a business's team (K-5-04), also the messages they wrote for the business in its conversations,
 * without the buyers' (their copy is the seller's and the buyer's) [A]. Closing needs
 * nothing here: no one can write to a closed account (`member_unavailable`). Erasing keeps the
 * messages for the other member until the conversation's own period ends (24 months after its last
 * message, 11 §7) [A], under a name that is no longer shown; it removes the member's blocks, and
 * the link between them and the numbers they were shown (the hashed rows stay their 12 months).
 */
final readonly class MessagingPersonalData implements PersonalData
{
    public function __construct(
        private AdCards $cards,
        private Members $members,
    ) {}

    public function name(): string
    {
        return 'messaging';
    }

    public function export(int $memberId): array
    {
        $conversations = Conversation::query()->where('buyer_id', $memberId)->orWhere('seller_id', $memberId)->orderBy('id')->get();
        // Conversations of a business the member wrote in for its team (K-5-04).
        $team = Conversation::query()->whereIn('id', Message::query()->where('sender_id', $memberId)->whereNotIn('conversation_id', $conversations->pluck('id'))->distinct()->select('conversation_id'))
            ->orderBy('id')->get();
        $reveals = ContactReveal::query()->where('viewer_user_id', $memberId)->orderBy('id')->get();
        $cards = $this->cards->ofListings(
            array_values(array_unique([
                ...$conversations->pluck('listing_id')->map('intval')->all(),
                ...$team->pluck('listing_id')->map('intval')->all(),
                ...$reveals->pluck('listing_id')->map('intval')->all(),
            ])),
            Locale::English,
        );
        $written = Message::query()->whereIn('conversation_id', $team->pluck('id'))->where('sender_id', $memberId)->orderBy('id')->get()->groupBy('conversation_id');
        $messages = Message::query()->whereIn('conversation_id', $conversations->pluck('id'))->orderBy('id')->get()->groupBy('conversation_id');

        $blocked = DB::table('user_blocks')->where('blocker_id', $memberId)->orderBy('created_at')->get();

        return array_filter([
            'conversations' => $conversations->map(static fn (Conversation $conversation): array => [
                'id' => $conversation->public_id,
                'ad' => ($cards[$conversation->listing_id] ?? null)?->publicId,
                'ad_title' => ($cards[$conversation->listing_id] ?? null)?->title,
                'you_were' => $conversation->buyer_id === $memberId ? 'buyer' : 'seller',
                'started_at' => $conversation->created_at->toIso8601ZuluString(),
                'messages' => ($messages[$conversation->id] ?? collect())->map(static fn (Message $message): array => [
                    // `team`: a member of the seller's business's team wrote it for the seller (K-5-04).
                    'from' => match (true) {
                        $message->sender_id === $memberId => 'you',
                        ! $conversation->isBuyer($memberId) && ! $conversation->isBuyer($message->sender_id) => 'team',
                        default => 'other',
                    },
                    'kind' => $message->kind,
                    'text' => $message->body,
                    // A price offered, or the answer to one (K-5-13), in minor units; null for other kinds.
                    'offer' => $message->meta['offer'] ?? $message->meta['answer'] ?? null,
                    'sent_at' => $message->created_at?->toIso8601ZuluString(),
                    'read_at' => $message->read_at?->toIso8601ZuluString(),
                ])->values()->all(),
            ])->all(),
            'messages_for_your_team' => $team->map(static fn (Conversation $conversation): array => [
                'id' => $conversation->public_id,
                'ad' => ($cards[$conversation->listing_id] ?? null)?->publicId,
                'ad_title' => ($cards[$conversation->listing_id] ?? null)?->title,
                'messages' => ($written[$conversation->id] ?? collect())->map(static fn (Message $message): array => [
                    'text' => $message->body,
                    'sent_at' => $message->created_at?->toIso8601ZuluString(),
                ])->values()->all(),
            ])->all(),
            'numbers_seen' => $reveals->map(static fn (ContactReveal $reveal): array => [
                'ad' => ($cards[$reveal->listing_id] ?? null)?->publicId,
                'how' => $reveal->kind,
                'at' => $reveal->created_at->toIso8601ZuluString(),
            ])->all(),
            'blocked_members' => $blocked->map(fn (object $block): array => [
                'member' => $this->members->find((int) $block->blocked_id)?->publicId,
                'since' => CarbonImmutable::parse((string) $block->created_at, 'UTC')->toIso8601ZuluString(),
            ])->all(),
        ], static fn (array $rows): bool => $rows !== []);
    }

    public function close(int $memberId): void
    {
        // Nothing: a closed account cannot be written to, and its conversations stay for the other side.
    }

    public function erase(int $memberId): int
    {
        return DB::table('user_blocks')->where('blocker_id', $memberId)->orWhere('blocked_id', $memberId)->delete()
            + ContactReveal::query()->where('viewer_user_id', $memberId)->update(['viewer_user_id' => null]);
    }
}
