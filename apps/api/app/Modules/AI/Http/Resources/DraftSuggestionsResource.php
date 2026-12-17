<?php

declare(strict_types=1);

namespace App\Modules\AI\Http\Resources;

use App\Modules\AI\Contracts\DraftSuggestionsData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A draft's details suggested from its photos (D29).
 *
 * @mixin DraftSuggestionsData
 */
final class DraftSuggestionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DraftSuggestionsData $data */
        $data = $this->resource;

        return [
            // off: show nothing; pending: ask again in about 5 seconds; ready: offer the fields; none: show nothing.
            'status' => $data->status,
            // How many photos were read.
            'photos' => $data->photos,
            /** @var array<string, array{value: string, source: string}> Field key => the suggested option and where it came from: "photo" (read from the photos) or "implied" (follows from another suggestion). Fill only fields the seller has not filled, and mark them; the seller saves them with the details as usual. */
            'fields' => (object) $data->fields,
        ];
    }
}
