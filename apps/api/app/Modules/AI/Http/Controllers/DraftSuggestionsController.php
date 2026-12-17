<?php

declare(strict_types=1);

namespace App\Modules\AI\Http\Controllers;

use App\Modules\AI\Contracts\DraftSuggestions;
use App\Modules\AI\Http\Resources\DraftSuggestionsResource;
use App\Modules\Listings\Contracts\Drafts;
use App\Shared\Http\ApiException;
use Illuminate\Http\Request;

final readonly class DraftSuggestionsController
{
    public function __construct(
        private Drafts $drafts,
        private DraftSuggestions $suggestions,
    ) {}

    /**
     * Details suggested from a draft's photos (D29): read by our own photo reader after the photos
     * step, for the seller to check on the details step. Only for a new ad, and only while the
     * feature is on (otherwise `off`). Scores are never sent.
     *
     * @throws ApiException not_found
     */
    public function __invoke(Request $request, string $id): DraftSuggestionsResource
    {
        $draft = $this->drafts->find($id);
        if ($draft === null || $draft->userId !== (int) $request->user()?->getAuthIdentifier()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return new DraftSuggestionsResource($this->suggestions->forDraft($draft->publicId, $draft->isNew));
    }
}
