<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * What other modules may know of a conversation (K-4-07): who its two sides are, and which ad it
 * is about. For Trust, to file a member's report on a conversation they are in.
 *
 * A message's text leaves Messaging only through `transcript`, for a moderator handling a report
 * on the conversation (K-4-08). The back office reads it and audits each opening.
 */
interface Conversations
{
    /**
     * The conversation, when the member is one of its two sides, or a member of a business's team
     * who may answer it for the seller (K-5-04); otherwise null.
     */
    public function ofMember(string $publicId, int $memberId): ?ConversationParties;

    /** The conversation by its id, for staff (K-4-08). */
    public function find(int $id): ?ConversationParties;

    /** The conversation by its public id, for staff naming it in a legal request (K-4-20). */
    public function findByPublicId(string $publicId): ?ConversationParties;

    /**
     * Its latest messages, oldest first: at most `$limit`.
     *
     * @return list<TranscriptMessage>
     */
    public function transcript(int $id, int $limit): array;

    /** One message of the conversation by its public id, for a report that points at it (K-4-08); null when it is not in it. */
    public function message(int $conversationId, string $messageId): ?TranscriptMessage;

    /**
     * A photo sent in the conversation (K-5-12), as WebP, for staff reading it for a report; null
     * when the message is not a photo of this conversation, or the photo is gone.
     */
    public function image(int $conversationId, string $messageId): ?string;
}
