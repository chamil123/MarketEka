<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Listings\Contracts\AdFigureRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One ad in a business's figures (K-5-08): what it had in the period, whose it is, and what an ad
 * of its category had on average then, to compare.
 *
 * @property array{ad: AdFigureRow, seller: array{id: string, name: string|null, you: bool}|null} $resource
 */
final class AdFigureRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ad = $this->resource['ad'];

        return [
            'id' => $ad->publicId,
            'slug' => $ad->slug,
            'title' => $ad->title,
            /** @var string|null The language its title is written in: en, si or ta; null when mixed. */
            'text_lang' => $ad->textLang,
            /** @var 'pending_review'|'live'|'returned'|'paused'|'sold'|'expired'|'removed' */
            'status' => $ad->status->value,
            /** @var bool Buyers can open its page now: live, and not held. */
            'shown' => $ad->shown(),
            /** @var array{slug: string, name: string} */
            'category' => ['slug' => $ad->categorySlug, 'name' => $ad->categoryName],
            /** @var array{id: string, name: string|null, you: bool}|null The team member whose ad it is. */
            'seller' => $this->resource['seller'],
            /** @var array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int} Its figures in the period; `contacts` adds numbers shown, WhatsApp opened and chats. */
            'figures' => $ad->counts->toArray(),
            /** @var int|null The views an ad of its category had on average in the same days, over the category's ads seen at least once; null when none was. */
            'category_views' => $ad->categoryViews,
        ];
    }
}
