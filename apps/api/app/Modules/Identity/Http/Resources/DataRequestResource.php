<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Shared\Privacy\DataRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's request for a copy of their data (K-4-18), as their account page shows it.
 *
 * @mixin DataRequest
 */
final class DataRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            /**
             * A member sees only their own copies and their account's closing; a copy prepared for an
             * authority (K-4-20) is never shown to them.
             *
             * @var 'export'|'deletion'
             */
            'type' => $this->type->value,
            /** Open while the copy is prepared; done once it can be (or could be) downloaded. */
            'status' => $this->status->value,
            /** It can be downloaded now. */
            'ready' => $this->ready(),
            'requested_at' => $this->created_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            /** Until then it can be downloaded (UTC); null while it is prepared. */
            'expires_at' => $this->file_expires_at?->toIso8601ZuluString(),
            /** The file's size in bytes, once prepared. */
            'bytes' => $this->file_bytes,
            'downloaded_at' => $this->downloaded_at?->toIso8601ZuluString(),
        ];
    }
}
