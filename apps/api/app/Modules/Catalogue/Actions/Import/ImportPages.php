<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Models\Page;
use RuntimeException;

/**
 * Loads the help pages and the about page from data/policy/out/policy.json (K-4-21). Idempotent:
 * a page is matched by its key; one that left the pack is retired, never deleted (its address may
 * be linked from elsewhere, and the audit log names it).
 */
final class ImportPages
{
    public function __invoke(string $policyJson): ImportResult
    {
        $policy = json_decode((string) file_get_contents($policyJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($policy) || ! isset($policy['pages']) || ! is_array($policy['pages'])) {
            throw new RuntimeException("{$policyJson} has no pages");
        }

        $result = new ImportResult('pages');
        /** @var array<string, Page> $existing */
        $existing = Page::query()->get()->keyBy('key')->all();
        $seen = [];

        foreach (array_values($policy['pages']) as $position => $row) {
            $row = (array) $row;
            $key = (string) $row['key'];
            $page = $existing[$key] ?? new Page(['key' => $key]);

            $values = ['group' => (string) $row['group'], 'position' => $position, 'status' => 'active'];
            foreach (['title', 'summary', 'body'] as $field) {
                foreach (['en', 'si', 'ta'] as $code) {
                    $values["{$field}_{$code}"] = (string) $row["{$field}_{$code}"];
                }
            }
            $page->fill($values);

            $wasCreated = ! $page->exists;
            $wasChanged = $page->isDirty();
            $page->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$key] = true;
        }

        foreach ($existing as $key => $page) {
            if (! isset($seen[$key]) && $page->status !== 'retired') {
                $page->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }
}
