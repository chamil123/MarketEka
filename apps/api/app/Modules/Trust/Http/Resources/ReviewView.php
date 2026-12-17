<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Resources;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Models\Review;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Script;

/**
 * Reviews in the shape the API shows them (K-5-09), with the reviewer's chosen name, the ad's title
 * and the tags in the request's language. Names and titles are read once per request.
 */
final class ReviewView
{
    /** @var array<int, string|null> */
    private array $names = [];

    /** @var array<int, array{id: string, title: string}|null> */
    private array $ads = [];

    public function __construct(
        private readonly Members $members,
        private readonly ListingStates $listings,
    ) {}

    /**
     * @return array{id: string, rating: int, tags: list<array{key: string, label: string}>, body: string|null, text_lang: string|null, reviewer: array{name: string|null}, ad: array{id: string, title: string}|null, created_at: string|null, reply: array{body: string, text_lang: string|null, at: string|null}|null}
     */
    public function public(Review $review, Locale $locale): array
    {
        return [
            'id' => $review->public_id,
            'rating' => $review->rating,
            /** @var list<array{key: string, label: string}> */
            'tags' => array_map(static fn (string $tag): array => ['key' => $tag, 'label' => (string) __("trust::reviews.tags.{$tag}", [], $locale->value)], $review->tags ?? []),
            'body' => $review->body,
            'text_lang' => self::lang($review->text_script),
            'reviewer' => ['name' => $review->reviewer_id === null ? null : $this->name($review->reviewer_id)],
            'ad' => $this->ad($review->listing_id),
            'created_at' => $review->created_at?->toIso8601ZuluString(),
            'reply' => $review->seller_reply === null ? null : ['body' => $review->seller_reply, 'text_lang' => self::lang($review->reply_script), 'at' => $review->replied_at?->toIso8601ZuluString()],
        ];
    }

    /** @return array{id: string, title: string}|null */
    public function ad(int $listingId): ?array
    {
        if (! array_key_exists($listingId, $this->ads)) {
            $ad = $this->listings->findById($listingId);
            $this->ads[$listingId] = $ad === null ? null : ['id' => $ad->publicId, 'title' => $ad->title];
        }

        return $this->ads[$listingId];
    }

    public function name(int $memberId): ?string
    {
        if (! array_key_exists($memberId, $this->names)) {
            $this->names[$memberId] = $this->members->find($memberId)?->displayName;
        }

        return $this->names[$memberId];
    }

    public static function lang(?string $script): ?string
    {
        return $script === null ? null : Script::tryFrom($script)?->locale()?->value;
    }
}
