<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\PageGroup;
use App\Modules\Catalogue\Contracts\Pages;
use App\Modules\Catalogue\Models\Page;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

final class EloquentPages implements Pages
{
    public function all(Locale $locale, ?PageGroup $group = null): array
    {
        $pages = [];
        foreach (self::active() as $page) {
            if ($group === null || $page['group'] === $group->value) {
                $pages[] = [
                    'key' => (string) $page['key'],
                    'group' => (string) $page['group'],
                    'title' => self::text($page, 'title', $locale),
                    'summary' => self::text($page, 'summary', $locale),
                ];
            }
        }

        return $pages;
    }

    public function find(string $key, Locale $locale): ?array
    {
        foreach (self::active() as $page) {
            if ($page['key'] === $key) {
                return [
                    'key' => (string) $page['key'],
                    'group' => (string) $page['group'],
                    'title' => self::text($page, 'title', $locale),
                    'summary' => self::text($page, 'summary', $locale),
                    'body' => self::text($page, 'body', $locale),
                    'updated_at' => is_string($page['updated_at'] ?? null) ? CarbonImmutable::parse($page['updated_at'])->utc()->toIso8601ZuluString() : null,
                ];
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private static function active(): array
    {
        /** @var list<array<string, mixed>> $pages */
        $pages = CatalogueCache::remember('pages', static fn (): array => Page::query()->where('status', 'active')->orderBy('position')->orderBy('key')->get()
            ->map(static fn (Page $page): array => [...$page->attributesToArray(), 'updated_at' => $page->updated_at?->toIso8601ZuluString()])->values()->all());

        return $pages;
    }

    /** @param array<string, mixed> $page */
    private static function text(array $page, string $field, Locale $locale): string
    {
        $text = $page["{$field}_{$locale->value}"] ?? null;
        if (! is_string($text) || $text === '') {
            $text = $page["{$field}_".Locale::fallback()->value] ?? '';
        }

        return is_string($text) ? $text : '';
    }
}
