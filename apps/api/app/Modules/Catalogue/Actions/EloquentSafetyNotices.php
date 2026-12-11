<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\SafetyNotice;
use App\Shared\I18n\Locale;

/** Read from the catalogue cache, which an import or a staff edit of the catalogue forgets. */
final class EloquentSafetyNotices implements SafetyNotices
{
    public function forCategory(int $categoryId, Locale $locale): ?array
    {
        /** @var array<string, mixed>|null $notice */
        $notice = CatalogueCache::remember("safety:{$categoryId}", static function () use ($categoryId): ?array {
            $id = Category::query()->whereKey($categoryId)->value('safety_notice_id');
            $notice = $id === null ? null : SafetyNotice::query()->whereKey($id)->where('status', 'active')->first();

            return $notice?->attributesToArray();
        });

        return $notice === null ? null : self::full($notice, $locale);
    }

    public function all(Locale $locale): array
    {
        return array_map(static fn (array $notice): array => [
            'key' => (string) $notice['key'],
            'title' => self::text($notice, 'title', $locale),
            'short' => self::text($notice, 'short', $locale),
        ], self::active());
    }

    public function find(string $key, Locale $locale): ?array
    {
        foreach (self::active() as $notice) {
            if ($notice['key'] === $key) {
                return self::full($notice, $locale);
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private static function active(): array
    {
        /** @var list<array<string, mixed>> $notices */
        $notices = CatalogueCache::remember('safety:all', static fn (): array => SafetyNotice::query()->where('status', 'active')->orderBy('id')->get()
            ->map(static fn (SafetyNotice $notice): array => $notice->attributesToArray())->values()->all());

        return $notices;
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return array{key: string, title: string, short: string, checklist: list<string>}
     */
    private static function full(array $notice, Locale $locale): array
    {
        $checklist = $notice["checklist_{$locale->value}"] ?? $notice['checklist_en'] ?? [];

        return [
            'key' => (string) $notice['key'],
            'title' => self::text($notice, 'title', $locale),
            'short' => self::text($notice, 'short', $locale),
            'checklist' => array_values(array_map('strval', is_array($checklist) ? $checklist : (array) json_decode((string) $checklist, true))),
        ];
    }

    /** @param array<string, mixed> $notice */
    private static function text(array $notice, string $field, Locale $locale): string
    {
        $text = $notice["{$field}_{$locale->value}"] ?? null;
        if (! is_string($text) || $text === '') {
            $text = $notice["{$field}_en"] ?? '';
        }

        return is_string($text) ? $text : '';
    }
}
