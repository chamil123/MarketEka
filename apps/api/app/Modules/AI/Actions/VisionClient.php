<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The photo reader (apps/vision): photos and the lists of words in, ranked scores out. It runs on
 * our own private network; nothing leaves the server (D29). A failure throws, so the job retries
 * once; the seller never sees it.
 */
class VisionClient
{
    public static function configured(): bool
    {
        return trim((string) config('ai.service.url', '')) !== '';
    }

    /**
     * @param  list<LabelSet>  $sets
     * @param  list<string>  $photos  JPEG or WebP bytes
     * @return array{model: string, photos: int, fields: array<string, list<array{label: string, score: float, match?: float}>>}
     *
     * @throws RequestException|RuntimeException
     */
    public function classify(array $sets, array $photos): array
    {
        $spec = [];
        foreach ($sets as $set) {
            $spec[$set->field] = ['prompt' => $set->prompt, 'labels' => $set->labels];
        }

        $request = Http::withToken((string) config('ai.service.token', ''))
            ->timeout((int) config('ai.service.timeout', 60))
            ->acceptJson();
        foreach ($photos as $index => $bytes) {
            $request = $request->attach('images[]', $bytes, "photo-{$index}.webp");
        }

        $answer = $request->post(rtrim((string) config('ai.service.url'), '/').'/v1/classify', ['spec' => json_encode(['fields' => $spec], JSON_THROW_ON_ERROR)])
            ->throw()
            ->json();

        if (! is_array($answer) || ! is_string($answer['model'] ?? null) || ! is_array($answer['fields'] ?? null)) {
            throw new RuntimeException('The photo reader answered in an unknown shape.');
        }

        $fields = [];
        foreach ($answer['fields'] as $key => $ranked) {
            if (! is_array($ranked)) {
                continue;
            }
            $fields[(string) $key] = array_values(array_filter(
                array_map(static fn (mixed $item): ?array => is_array($item) && is_string($item['label'] ?? null) && is_numeric($item['score'] ?? null)
                    ? ['label' => $item['label'], 'score' => (float) $item['score'], ...(is_numeric($item['match'] ?? null) ? ['match' => (float) $item['match']] : [])]
                    : null, $ranked),
            ));
        }

        return ['model' => $answer['model'], 'photos' => (int) ($answer['photos'] ?? count($photos)), 'fields' => $fields];
    }
}
