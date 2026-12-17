<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\Media\CleanImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where a conversation's photos are kept (K-5-12, MSG-06): a private disk (`chat.images.disk`),
 * one folder per conversation, two files per photo (the one for the screen and a small one for
 * the conversation). Only the cleaned copies are kept (ImageProcessor: no metadata, no location);
 * nothing here is ever public: the people in the conversation read a photo through the API, and
 * staff through the back office when the conversation is reported.
 */
final class ChatImages
{
    public const string FULL = 'full';

    public const string THUMB = 'thumb';

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('chat.images.disk', 'local'));
    }

    public function folder(string $conversationPublicId): string
    {
        return 'chat/'.$conversationPublicId;
    }

    public function key(string $conversationPublicId, string $messagePublicId, string $size): string
    {
        return $this->folder($conversationPublicId).'/'.$messagePublicId.($size === self::THUMB ? '-t' : '').'.webp';
    }

    /**
     * Keeps the cleaned photo of a message, and gives what the message records about it.
     *
     * @return array{width: int, height: int, thumb_width: int, thumb_height: int}
     */
    public function store(Conversation $conversation, string $messagePublicId, CleanImage $image): array
    {
        $disk = $this->disk();
        $disk->put($this->key($conversation->public_id, $messagePublicId, self::FULL), $image->screen);
        $disk->put($this->key($conversation->public_id, $messagePublicId, self::THUMB), $image->thumbnail);

        return ['width' => $image->screenWidth, 'height' => $image->screenHeight, 'thumb_width' => $image->thumbWidth, 'thumb_height' => $image->thumbHeight];
    }

    /** The photo's bytes (WebP), or null when the message has none or it is gone. */
    public function bytes(Conversation $conversation, Message $message, string $size): ?string
    {
        if ($message->kind !== Message::IMAGE || $message->conversation_id !== $conversation->id) {
            return null;
        }
        $key = $this->key($conversation->public_id, $message->public_id, $size === self::THUMB ? self::THUMB : self::FULL);
        $disk = $this->disk();

        return $disk->exists($key) ? (string) $disk->get($key) : null;
    }

    /** Deletes one message's photo (a message that could not be stored). */
    public function delete(Conversation $conversation, string $messagePublicId): void
    {
        $this->disk()->delete([
            $this->key($conversation->public_id, $messagePublicId, self::FULL),
            $this->key($conversation->public_id, $messagePublicId, self::THUMB),
        ]);
    }

    /** Deletes every photo of a conversation, with the conversation (retention). */
    public function deleteConversation(string $conversationPublicId): void
    {
        $this->disk()->deleteDirectory($this->folder($conversationPublicId));
    }
}
