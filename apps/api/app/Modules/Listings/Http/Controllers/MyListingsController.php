<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\AdFlags;
use App\Modules\Listings\Actions\DraftPhotos;
use App\Modules\Listings\Actions\EditListing;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Actions\Stats\ListingStatistics;
use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Http\Resources\DraftResource;
use App\Modules\Listings\Http\Resources\MyListingResource;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The member's own ads (K-2-08, K-2-14; 09 §5.9 "My ads"): by status, each with its history; and
 * what the seller may do with one: change it (or fix and resubmit a returned one), pause and
 * resume it, mark it sold, renew it for free once it has ended (BR3), and delete it.
 */
final class MyListingsController
{
    /** Ads on one page of the list. */
    private const int PAGE = 20;

    public function __construct(
        private readonly ListingStateMachine $lifecycle,
        private readonly EditListing $edits,
        private readonly DraftPhotos $photos,
        private readonly ListingStatistics $statistics,
        private readonly AdFlags $flags,
    ) {}

    /**
     * The member's ads, the most recently changed first, of one status when `status` is given
     * (live, pending_review, returned, paused, sold, expired, removed). Drafts are at
     * GET /posting/drafts.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in(self::statuses())],
        ]);

        $ads = Listing::query()->with(['media', 'statusHistory'])->where('user_id', self::userId($request))
            ->where('status', '!=', ListingStatus::Draft->value)
            ->when(isset($data['status']), static fn ($query) => $query->where('status', (string) $data['status']))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(self::PAGE);
        // The page's figures in two queries (K-4-16).
        $this->statistics->preload(array_values(array_map('intval', $ads->getCollection()->modelKeys())));

        return MyListingResource::collection($ads);
    }

    /**
     * How many of the member's ads have each status, for the tabs of "My ads".
     */
    public function counts(Request $request): JsonResponse
    {
        $counts = Listing::query()->where('user_id', self::userId($request))->where('status', '!=', ListingStatus::Draft->value)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        $all = [];
        foreach (self::statuses() as $status) {
            $all[$status] = (int) ($counts[$status] ?? 0);
        }

        return response()->json([
            /** @var array<string, int> Status => how many: live, pending_review, returned, paused, sold, expired, removed. */
            'data' => $all,
        ]);
    }

    /**
     * One of the member's ads, with its status, its history and the usual review time.
     *
     * @throws ApiException not_found (another member's ad, or none)
     */
    public function show(Request $request, string $id): MyListingResource
    {
        return new MyListingResource(self::find($request, $id));
    }

    /**
     * Takes a live ad off the site for now; it keeps its end date.
     *
     * @throws ApiException not_found, listing_move_not_allowed
     */
    public function pause(Request $request, string $id): MyListingResource
    {
        return self::answer($this->lifecycle->pause(self::find($request, $id), self::userId($request)));
    }

    /**
     * Puts a paused ad back on the site, until its end date.
     *
     * @throws ApiException not_found, listing_move_not_allowed (also when it has ended meanwhile: renew it)
     */
    public function resume(Request $request, string $id): MyListingResource
    {
        return self::answer($this->lifecycle->resume(self::find($request, $id), self::userId($request)));
    }

    /**
     * Marks a live or paused ad sold: it says so for 30 days, then goes (12 §3.6).
     *
     * @throws ApiException not_found, listing_move_not_allowed
     */
    public function sold(Request $request, string $id): MyListingResource
    {
        return self::answer($this->lifecycle->markSold(self::find($request, $id), self::userId($request)));
    }

    /**
     * Runs an ended ad again, free, for its category's lifetime (BR3).
     *
     * @throws ApiException not_found, listing_move_not_allowed
     */
    public function renew(Request $request, string $id): MyListingResource
    {
        return self::answer($this->lifecycle->renew(self::find($request, $id), self::userId($request)));
    }

    /**
     * Marks a live or paused ad reserved for a buyer, or available again (K-5-07, BIZ-08). It stays
     * on the site, labelled "Reserved"; nothing is reviewed.
     *
     * @throws ApiException not_found, flag_not_switchable (409)
     */
    public function reserved(Request $request, string $id): MyListingResource
    {
        $data = $request->validate(['reserved' => ['required', 'boolean']]);
        [$listing] = $this->flags->set($id, AdFlag::Reserved, (bool) $data['reserved'], [self::userId($request)]);

        return self::answer($listing);
    }

    /**
     * Opens an ad for changing: a draft of the posting wizard filled from it (the same one while
     * it is open). Change the steps, then POST /posting/drafts/{id}/submit to save. Changes to the
     * text, photos, fields or place go back to review; a new price shows at once. A returned ad
     * is fixed this way and sent again.
     *
     * @throws ApiException not_found, edit_not_allowed (409: in review, sold, ended or removed)
     */
    public function edit(Request $request, string $id): DraftResource
    {
        return new DraftResource($this->edits->start(self::find($request, $id)));
    }

    /**
     * Deletes the ad for its seller: it leaves the site and the list at once. It is kept, hidden,
     * for the retention period (11 §5).
     *
     * @throws ApiException not_found
     */
    public function destroy(Request $request, string $id): Response
    {
        $listing = self::find($request, $id);
        $draft = ListingDraft::query()->where('listing_id', $listing->id)->first();
        if ($draft !== null) {
            $this->photos->discardAll($draft);
            $draft->delete();
        }
        $listing->delete();
        event(new ListingDeleted($listing->id, $listing->public_id, $listing->user_id, $listing->status));

        return response()->noContent();
    }

    /** @return list<string> */
    private static function statuses(): array
    {
        return array_values(array_filter(ListingStatus::values(), static fn (string $status): bool => $status !== ListingStatus::Draft->value));
    }

    private static function find(Request $request, string $id): Listing
    {
        return Listing::query()->with(['media', 'statusHistory'])
            ->where('public_id', $id)->where('user_id', self::userId($request))->where('status', '!=', ListingStatus::Draft->value)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    private static function answer(Listing $listing): MyListingResource
    {
        return new MyListingResource($listing->load(['media', 'statusHistory']));
    }

    private static function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
