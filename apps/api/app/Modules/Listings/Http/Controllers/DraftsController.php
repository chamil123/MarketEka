<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Actions\DraftPhotos;
use App\Modules\Listings\Actions\DraftProgress;
use App\Modules\Listings\Actions\DraftSteps;
use App\Modules\Listings\Actions\Posting;
use App\Modules\Listings\Actions\ScheduledDrafts;
use App\Modules\Listings\Http\Resources\DraftResource;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DraftsController
{
    /** At most this many drafts are listed: the newest. */
    private const int LIST = 20;

    public function __construct(
        private readonly Posting $posting,
        private readonly DraftSteps $steps,
        private readonly DraftPhotos $photos,
        private readonly DraftProgress $progress,
        private readonly ScheduledDrafts $scheduled,
        private readonly Limits $limits,
        private readonly Members $members,
    ) {}

    /**
     * Saves a step of a draft (09 §5.5: every step saves), checked with the rules the ad will be
     * saved with. Step 3 is `details`; step 4 is `place` and `contact` together. Nothing is saved
     * when something is wrong: the answer names each field to fix, in the request's language.
     *
     * A price outside the category's usual range is refused once, at `details.price_confirmed`:
     * send `price_confirmed: true` when the seller confirms it is right.
     *
     * @throws ApiException not_found
     * @throws ValidationException details.values.<field>, details.title, details.description, details.price, details.price_confirmed, place.district, place.city, contact.phones.<n>, contact.whatsapp
     */
    public function update(Request $request, string $id): DraftResource
    {
        $data = $request->validate([
            // Step 3, the details: the category's fields (GET /categories/{slug}/form), as for /form/check.
            'details' => ['sometimes', 'array'],
            /** @var array<string, mixed> Field key => value, as POST /categories/{slug}/form/check takes them. */
            'details.values' => ['required_with:details', 'array'],
            'details.title' => ['nullable', 'string', 'max:500'],
            'details.description' => ['nullable', 'string', 'max:20000'],
            // As the seller typed it: 4850000, "48.5 lakhs", "Rs. 4.85 mn".
            'details.price' => ['nullable', 'string', 'max:40'],
            // The seller confirms a price outside the category's usual range.
            'details.price_confirmed' => ['sometimes', 'boolean'],
            'details.negotiable' => ['sometimes', 'boolean'],
            // Step 4, where the item is: a district and one of its towns (GET /locations).
            'place' => ['required_with:contact', 'array'],
            'place.district' => ['required_with:place', 'string', 'max:96'],
            'place.city' => ['required_with:place', 'string', 'max:96'],
            // Step 4, how buyers reach the seller: chat always; and any of the seller's verified numbers (GET /me/phones).
            'contact' => ['required_with:place', 'array'],
            'contact.phones' => ['present_with:contact', 'array', 'max:'.DraftSteps::PHONES_MAX],
            'contact.phones.*' => ['string', 'max:32'],
            // Buyers may also write on WhatsApp to those numbers.
            'contact.whatsapp' => ['sometimes', 'boolean'],
        ]);

        $draft = self::draft($request, $id);
        if (isset($data['details'])) {
            $draft = $this->steps->details($draft, (array) $data['details']);
        }
        if (isset($data['place'], $data['contact'])) {
            $draft = $this->steps->placeAndContact($draft, (array) $data['place'], (array) $data['contact']);
        }

        return new DraftResource($draft);
    }

    /**
     * The member's unfinished ads, the most recently changed first, to continue on any device.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return DraftResource::collection(
            ListingDraft::query()->with('media')->where('user_id', self::userId($request))->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LIST)->get(),
        );
    }

    /**
     * Starts an ad in a category (09 §5.5 step 1), with the values a suggestion gave. The same
     * checks as GET /posting/quote run first.
     *
     * @throws ApiException as GET /posting/quote
     * @throws ValidationException presets.* when a value is not an option of its field
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The category's web address.
            'category' => ['required', 'string', 'max:96'],
            'ad_type' => ['required', Rule::enum(AdType::class)],
            // Values to start with, as a suggestion gives them: [{"key": "vehicle_brand", "value": "toyota"}, …].
            'presets' => ['sometimes', 'array', 'max:5'],
            'presets.*.key' => ['required', 'string', 'max:64'],
            'presets.*.value' => ['required', 'string', 'max:96'],
        ]);

        $presets = [];
        foreach ((array) ($data['presets'] ?? []) as $preset) {
            $presets[(string) $preset['key']] = (string) $preset['value'];
        }
        $draft = $this->posting->start(self::userId($request), (string) $data['category'], AdType::from((string) $data['ad_type']), $presets);

        return (new DraftResource($draft))->response()->setStatusCode(201);
    }

    /**
     * One of the member's drafts.
     *
     * @throws ApiException not_found
     */
    public function show(Request $request, string $id): DraftResource
    {
        return new DraftResource(self::draft($request, $id));
    }

    /**
     * Discards a draft, with its photos.
     *
     * @throws ApiException not_found
     */
    public function destroy(Request $request, string $id): Response
    {
        $draft = self::draft($request, $id);
        $this->photos->discardAll($draft);
        $draft->delete();

        return response()->noContent();
    }

    /**
     * Saves what the seller has typed on a step so far (K-2-09).
     *
     * The website sends it a moment after each pause in typing, and when the page is left, so an
     * unfinished ad survives a closed tab or a weak signal and can be finished on another device.
     * It is kept as typed, without checking it against the category's form (the step's own save,
     * PATCH, does that, and clears it), and is given back with the draft as `progress`.
     */
    public function progress(Request $request, string $id): DraftResource
    {
        $data = $request->validate([
            // details: step 3 (values, title, description, price, price_confirmed, negotiable); place: step 4 (district, city, phones, whatsapp).
            'step' => ['required', 'string', Rule::in(DraftProgress::STEPS)],
            /** @var array<string, mixed> The step's form as typed: only its own fields are kept. */
            'data' => ['present', 'array'],
        ]);

        return new DraftResource($this->progress->save(self::draft($request, $id), (string) $data['step'], (array) $data['data']));
    }

    /**
     * Posts a finished new ad later (K-5-07, LST-11): it is sent for review at `at`, with every
     * check that "Post" makes, and goes live once reviewed. `at` from 10 minutes to 30 days ahead;
     * null takes the time away. Choosing a time counts as posting towards the day's limit.
     *
     * @throws ApiException not_found; schedule_new_only, schedule_incomplete (422)
     * @throws ValidationException at
     * @throws TooManyAttempts ad_posting, ad_posting_trader
     */
    public function schedule(Request $request, string $id): DraftResource
    {
        $data = $request->validate([
            // When to send it for review, ISO 8601 with its offset; null: not later.
            'at' => ['present', 'nullable', 'date'],
        ]);
        $draft = self::draft($request, $id);
        $at = $data['at'] === null ? null : CarbonImmutable::parse((string) $data['at'])->utc();
        $limit = SubmitDraftController::limitFor($this->members, self::userId($request));
        // Counted once, when a time is first chosen; moving it or taking it away does not count again.
        $counts = $at !== null && $draft->submit_at === null;
        if ($counts) {
            $this->limits->check($limit, $request);
        }
        $draft = $this->scheduled->schedule($draft, $at);
        if ($counts) {
            $this->limits->hit($limit, $request);
        }

        return new DraftResource($draft);
    }

    private static function draft(Request $request, string $id): ListingDraft
    {
        return ListingDraft::query()->where('public_id', $id)->where('user_id', self::userId($request))->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    private static function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
