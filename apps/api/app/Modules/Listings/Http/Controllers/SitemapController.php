<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * The live ads for the website's XML sitemaps (K-3-16, 12 §3.4). Ads are split by their id into
 * files of `listings.sitemap.ads_per_file`: a file holds the same range of ads for ever, so an old
 * file changes only when one of its ads does, and the newest file grows. Only live ads are listed:
 * a sold, ended, removed or held ad leaves its file at once.
 */
final class SitemapController
{
    public function __construct(
        private readonly Markets $markets,
        private readonly PhotoFiles $files,
        private readonly Members $members,
    ) {}

    /**
     * The files of live ads.
     *
     * One entry per file that holds at least one live ad, with when any ad of its range last
     * changed (a sale or a removal counts, so a search engine reads the file again).
     *
     * @unauthenticated
     */
    public function index(): JsonResponse
    {
        $size = self::size();
        $rows = Listing::withTrashed()
            ->where('market_id', $this->markets->default()->id)
            ->selectRaw('id - id % ? AS first_id, MAX(updated_at) AS lastmod', [$size])
            ->groupByRaw('id - id % ?', [$size])
            ->havingRaw('SUM(CASE WHEN status = ? AND held_at IS NULL AND deleted_at IS NULL THEN 1 ELSE 0 END) > 0', [ListingStatus::Live->value])
            ->orderBy('first_id')
            ->get();

        return response()->json([
            'data' => [
                // Ads in one file at most.
                'per_file' => $size,
                // Each file: its number, and when an ad of its range last changed.
                'files' => $rows->map(static fn (Listing $row): array => [
                    'part' => intdiv((int) $row->getAttribute('first_id'), $size),
                    'lastmod' => self::time($row->getAttribute('lastmod')),
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * The live ads of one file.
     *
     * Each with its address parts, when it last changed, and its cover photo for image search.
     * An empty list for a file with none.
     *
     * @unauthenticated
     */
    public function part(int $part): JsonResponse
    {
        $size = self::size();
        $ads = Listing::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('status', ListingStatus::Live->value)->whereNull('held_at')
            ->where('id', '>=', $part * $size)->where('id', '<', ($part + 1) * $size)
            ->orderBy('id')
            ->get(['id', 'public_id', 'slug', 'updated_at', 'cover_media_id']);
        $covers = ListingMedia::query()->whereIn('id', $ads->pluck('cover_media_id')->filter()->all())->where('status', PhotoStatus::Ready->value)->get()->keyBy('id');

        return response()->json([
            /** @var list<array{id: string, slug: string, lastmod: string|null, image: string|null}> `image` is the cover photo's link, null without one. */
            'data' => $ads->map(function (Listing $ad) use ($covers): array {
                $cover = $ad->cover_media_id === null ? null : $covers->get($ad->cover_media_id);

                return [
                    'id' => (string) $ad->public_id,
                    'slug' => (string) $ad->slug,
                    'lastmod' => $ad->updated_at?->toIso8601ZuluString(),
                    'image' => $cover instanceof ListingMedia ? $this->files->publicLink($cover, 'full') : null,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * The sellers whose profile search engines may index (K-2-13, K-3-16): an active account with
     * at least `search.seller.index_from` live ads, the profile's own rule. With when one of
     * those ads last changed.
     *
     * @unauthenticated
     */
    public function sellers(): JsonResponse
    {
        $rows = Listing::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('status', ListingStatus::Live->value)->whereNull('held_at')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) >= ?', [max(1, (int) config('search.seller.index_from'))])
            ->orderBy('user_id')
            ->limit(50_000)
            ->selectRaw('user_id, MAX(updated_at) AS lastmod')
            ->get();
        $ids = $this->members->activePublicIds($rows->pluck('user_id')->map(intval(...))->all());

        return response()->json([
            // Each seller's public id, as in /seller/{id}, and when one of their live ads last changed.
            'data' => $rows->filter(static fn (Listing $row): bool => isset($ids[(int) $row->getAttribute('user_id')]))
                ->map(static fn (Listing $row): array => [
                    'id' => $ids[(int) $row->getAttribute('user_id')],
                    'lastmod' => self::time($row->getAttribute('lastmod')),
                ])->values()->all(),
        ]);
    }

    private static function size(): int
    {
        return max(1, (int) config('listings.sitemap.ads_per_file'));
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC')->toIso8601ZuluString() : null;
    }
}
