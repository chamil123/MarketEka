<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\VerificationLevel;
use App\Modules\Identity\Contracts\ConsentLedger;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\PlanAllowance;
use App\Shared\Time\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Step 1 of the posting wizard (K-2-02, 09 §5.5): where the ad goes, and what that means before
 * any field is filled (LST-04): free, runs N days until a date, reviewed first, and the free-ad
 * limit for private sellers when one is set (none at launch: BR2).
 *
 * Who may post here: an open category that takes ads, an ad type it allows, terms accepted, and
 * the verification it asks for (a verified phone for almost all). The same checks run for the
 * quote and for starting the draft, so the box never promises what posting would refuse.
 */
final class Posting
{
    public function __construct(
        private readonly Categories $categories,
        private readonly AttributeRules $forms,
        private readonly Members $members,
        private readonly ConsentLedger $consents,
        private readonly Markets $markets,
        private readonly PlanAllowance $plans,
    ) {}

    /**
     * @return array{rules: PostingRules, ad_type: AdType, expires_on: CarbonImmutable, limit: array{max: int, used: int}|null}
     *
     * @throws ApiException category_not_found, category_blocked, ad_type_not_allowed, account_restricted, posting_blocked (403: no new ads until a date, K-2-21), documents_pending, phone_required, verification_unavailable, free_limit_reached, plan_limit_reached (409, K-6-09)
     */
    public function quote(int $userId, string $categorySlug, ?AdType $adType): array
    {
        [$rules, $member, $adType] = $this->check($userId, $categorySlug, $adType);
        $today = CarbonImmutable::now($this->markets->default()->timezone)->startOfDay();

        return [
            'rules' => $rules,
            'ad_type' => $adType,
            'expires_on' => $today->addDays($rules->lifetimeDays),
            'limit' => $this->limit($rules, $member),
        ];
    }

    /**
     * Starts a draft in the category, with the values a suggestion gave (brand, model).
     *
     * @param  array<string, string>  $presets  field key => option value
     *
     * @throws ApiException as quote()
     * @throws ValidationException presets.* when a value is not an option of its field
     */
    public function start(int $userId, string $categorySlug, AdType $adType, array $presets): ListingDraft
    {
        [$rules, , $adType] = $this->check($userId, $categorySlug, $adType);

        return ListingDraft::query()->create([
            'user_id' => $userId,
            'category_id' => $rules->categoryId,
            'ad_type' => $adType,
            'payload' => ['attributes' => $this->checkPresets($rules, $presets)],
            'step' => 2,
        ]);
    }

    /**
     * The same checks again when a finished draft is posted (K-2-08): the category may have closed,
     * the terms changed or the limit been reached since the draft began. A change to an ad
     * (K-2-14) does not count that ad towards the limit.
     *
     * @return array{0: PostingRules, 1: MemberData}
     *
     * @throws ApiException as quote()
     */
    public function recheck(int $userId, int $categoryId, AdType $adType, ?int $exceptListingId = null): array
    {
        $slug = $this->categories->postingById($categoryId)->slug ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
        [$rules, $member] = $this->check($userId, $slug, $adType, $exceptListingId);

        return [$rules, $member];
    }

    /** @return array{0: PostingRules, 1: MemberData, 2: AdType} */
    private function check(int $userId, string $categorySlug, ?AdType $adType, ?int $exceptListingId = null): array
    {
        $rules = $this->categories->posting($categorySlug);
        if ($rules === null || ! $rules->open || ! $rules->leaf) {
            throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
        }
        if ($rules->reviewMode === ReviewMode::Blocked) {
            throw new ApiException('category_blocked', 'listings::errors.category_blocked', 403);
        }

        $adType ??= $rules->adTypes[0] ?? AdType::Sell;
        if (! $rules->allows($adType)) {
            throw new ApiException('ad_type_not_allowed', 'listings::errors.ad_type_not_allowed', 422, ['ad_type' => [__('listings::errors.ad_type_not_allowed')]]);
        }

        $member = $this->members->find($userId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        // A suspended or banned account is signed out already; this keeps a request that slips through from posting (K-2-21).
        if (! $member->isActive()) {
            throw new ApiException('account_restricted', 'listings::errors.account_restricted', 403);
        }
        if ($member->postingBlocked() && $member->postingBlockedUntil !== null) {
            $until = LocalTime::date($member->postingBlockedUntil, Locale::current(), $this->markets->default()->timezone);

            throw new ApiException('posting_blocked', 'listings::errors.posting_blocked', 403, params: ['date' => $until]);
        }
        if (! $this->consents->acceptedCurrentDocuments($userId)) {
            throw new ApiException('documents_pending', 'listings::errors.documents_pending', 409);
        }
        match ($rules->verification) {
            VerificationLevel::None => null,
            VerificationLevel::Phone => $member->hasVerifiedPhone() ? null : throw new ApiException('phone_required', 'listings::errors.phone_required', 403),
            // Identity and business checks open with K-4 (TRS-05); until then these categories wait.
            VerificationLevel::Id, VerificationLevel::Business => throw new ApiException('verification_unavailable', 'listings::errors.verification_unavailable', 403),
        };

        $limit = $this->limit($rules, $member, $exceptListingId);
        if ($limit !== null && $limit['used'] >= $limit['max']) {
            $top = $this->categories->postingById($rules->topCategoryId);
            $params = ['max' => $limit['max'], 'category' => $top?->name(Locale::current()) ?? $rules->name(Locale::current())];

            throw new ApiException('free_limit_reached', 'listings::errors.free_limit_reached', 409, params: $params);
        }
        // A verified business's plan (K-6-09), once plan limits are switched on (off at launch, BR2).
        $allowed = $this->plans->liveAds($member->id);
        if ($allowed !== null && $this->counted($member->id, $exceptListingId)->count() >= $allowed) {
            throw new ApiException('plan_limit_reached', 'listings::errors.plan_limit_reached', 409, params: ['max' => $allowed]);
        }

        return [$rules, $member, $adType];
    }

    /**
     * The free-ad limit of a private seller in this category's top category, when one is set
     * (07 §6: none at launch). Traders are not limited here.
     *
     * @return array{max: int, used: int}|null
     */
    private function limit(PostingRules $rules, MemberData $member, ?int $exceptListingId = null): ?array
    {
        if ($rules->freeActiveAdsPrivate === null || $member->kind !== MemberKind::Private) {
            return null;
        }

        $used = $this->counted($member->id, $exceptListingId)
            ->whereIn('category_id', $this->categories->withDescendants($rules->topCategoryId))->count();

        return ['max' => $rules->freeActiveAdsPrivate, 'used' => $used];
    }

    /**
     * The member's ads that count towards a limit (live, paused, waiting for review...), without
     * the one being changed (K-2-14).
     *
     * @return Builder<Listing>
     */
    private function counted(int $memberId, ?int $exceptListingId): Builder
    {
        $statuses = array_values(array_map(static fn (ListingStatus $s): string => $s->value, array_filter(ListingStatus::cases(), static fn (ListingStatus $s): bool => $s->countsTowardsLimit())));

        return Listing::query()->where('user_id', $memberId)->whereIn('status', $statuses)
            ->when($exceptListingId !== null, static fn (Builder $query) => $query->whereKeyNot($exceptListingId));
    }

    /**
     * Each preset must be an option of a field of the category's form, and a dependent choice
     * (a model) must belong to the chosen parent (its brand).
     *
     * @param  array<string, string>  $presets
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    private function checkPresets(PostingRules $rules, array $presets): array
    {
        if ($presets === []) {
            return [];
        }
        $form = $this->forms->formOf($rules->categoryId);
        $errors = [];

        foreach ($presets as $key => $value) {
            $field = $form?->field($key);
            $option = null;
            foreach ($field->options ?? [] as $candidate) {
                if ($candidate->value === $value) {
                    $option = $candidate;
                }
            }
            $parentOk = $field?->dependsOn === null || ($option !== null && ($presets[$field->dependsOn] ?? null) === $option->parent);
            if ($field === null || ! $field->hasOptions() || $option === null || ! $parentOk) {
                $errors["presets.{$key}"] = __('listings::errors.preset_invalid');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $presets;
    }
}
