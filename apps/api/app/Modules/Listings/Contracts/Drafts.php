<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Drafts of the posting wizard, read by other modules (D29: the AI module's suggestions).
 */
interface Drafts
{
    public function find(string $publicId): ?DraftFacts;

    /**
     * The bytes of the draft's first `$max` ready photos, cover first, in their 480 px size
     * (without the Marketeka mark). A photo whose file cannot be read is left out.
     *
     * @return list<string>
     */
    public function readyThumbnails(string $publicId, int $max): array;
}
