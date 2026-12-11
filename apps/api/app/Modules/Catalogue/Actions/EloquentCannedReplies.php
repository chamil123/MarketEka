<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Models\CannedReply;

/** Read from the catalogue cache, which an import or a staff edit forgets. */
final class EloquentCannedReplies implements CannedReplies
{
    public function active(): array
    {
        /** @var list<array{key: string, rule_code: string|null, text: array{en: string, si: string, ta: string}}> $replies */
        $replies = CatalogueCache::remember('canned_replies', static fn (): array => CannedReply::query()->where('status', 'active')
            ->orderBy('position')->orderBy('key')->get()
            ->map(static fn (CannedReply $reply): array => [
                'key' => $reply->key,
                'rule_code' => $reply->rule_code,
                'text' => ['en' => $reply->text_en, 'si' => $reply->text_si, 'ta' => $reply->text_ta],
            ])->values()->all());

        return $replies;
    }
}
