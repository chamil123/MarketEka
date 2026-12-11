<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\SubmitDraft;
use App\Modules\Listings\Http\Resources\MyListingResource;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SubmitDraftController
{
    public function __construct(
        private readonly SubmitDraft $submit,
        private readonly Limits $limits,
    ) {}

    /**
     * Posts a finished draft (K-2-08, step 5): it becomes an ad and is sent for review. Every step
     * is checked again first; the answer is the ad as its status page shows it. A refused post
     * does not count towards the daily limit (`ad_posting`). A draft that changes an ad (K-2-14)
     * is applied to it instead: a returned ad, or a change to the text, photos, fields or place,
     * goes back to review; a new price shows at once.
     *
     * @throws ApiException not_found; as GET /posting/quote; draft_incomplete (422, `fields` names the steps: photos, details, place); photos_processing (409); duplicate_ad (409: it repeats one of the member's ads on the site)
     * @throws ValidationException details.values.<field> when a value no longer fits the category's form
     * @throws TooManyAttempts ad_posting
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $draft = ListingDraft::query()->where('public_id', $id)->where('user_id', (int) $request->user()?->getAuthIdentifier())->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);

        // The daily limit counts new ads; saving a change to one (K-2-14) does not.
        $new = $draft->listing_id === null;
        if ($new) {
            $this->limits->check('ad_posting', $request);
        }
        $listing = $this->submit->submit($draft);
        if ($new) {
            $this->limits->hit('ad_posting', $request);
        }

        return (new MyListingResource($listing->load(['media', 'statusHistory'])))->response()->setStatusCode(201);
    }
}
