<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;

/**
 * From the photo reader's scores to suggestions (D29). Pure: no model, no database.
 *
 * - A field is suggested only when its best label is confident (`min_confidence`), clearly ahead
 *   of the next (`min_margin`), and fits the photo on its own (`min_match`: the photo reader's
 *   softmax names a winner even for a photo with nothing of the kind in it).
 * - A confident model ("Toyota Aqua") also gives its brand. When the brand read on its own
 *   disagrees, neither is trusted for the model, and the model is dropped.
 * - A field the seller has filled is never suggested; a model that does not belong to the brand
 *   the seller chose is dropped.
 * - Then what follows from each suggested option (`implies`, catalogue data: every Aqua is a
 *   hybrid), never over a value the seller gave or the photos suggested.
 * - Every value is an option of its field in this form, or it is left out.
 */
final readonly class ChooseSuggestions
{
    public function __construct(
        private float $minConfidence,
        private float $minMargin,
        private float $minMatch = 0.0,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (float) config('ai.suggestions.min_confidence', 0.45),
            (float) config('ai.suggestions.min_margin', 0.15),
            (float) config('ai.suggestions.min_match', 0.001),
        );
    }

    /**
     * @param  list<LabelSet>  $sets
     * @param  array<string, list<array{label: string, score: float|int, match?: float|int}>>  $scores  field => ranked labels, as the service returns them
     * @param  array<string, mixed>  $given  the values the seller has given
     * @return array<string, array{value: string, source: string, score?: float, from?: string}>
     */
    public function choose(CategoryForm $form, array $sets, array $scores, array $given): array
    {
        $filled = static fn (string $key): bool => isset($given[$key]) && $given[$key] !== '' && $given[$key] !== [];

        /** @var array<string, array{value: string, source: string, score?: float, from?: string}> $chosen */
        $chosen = [];
        $dependents = [];
        foreach ($sets as $set) {
            $best = $this->confident($scores[$set->field] ?? []);
            if ($best === null || ! isset($set->values[$best['label']])) {
                continue;
            }
            if ($set->parentField !== null) {
                $dependents[] = [$set, $best];

                continue;
            }
            if (! $filled($set->field)) {
                $chosen[$set->field] = ['value' => $set->values[$best['label']], 'score' => $best['score'], 'source' => 'photo'];
            }
        }

        foreach ($dependents as [$set, $best]) {
            $parentField = (string) $set->parentField;
            $parentValue = $set->parents[$best['label']] ?? null;
            $knownParent = $filled($parentField) ? (string) $given[$parentField] : ($chosen[$parentField]['value'] ?? null);
            if ($parentValue === null || $filled($set->field) || ($knownParent !== null && $knownParent !== $parentValue)) {
                continue;
            }
            $chosen[$set->field] = ['value' => $set->values[$best['label']], 'score' => $best['score'], 'source' => 'photo'];
            if (! $filled($parentField) && ! isset($chosen[$parentField])) {
                $chosen[$parentField] = ['value' => $parentValue, 'score' => $best['score'], 'source' => 'photo'];
            }
        }

        foreach ($chosen as $key => $suggestion) {
            $option = $form->field($key)?->option($suggestion['value']);
            foreach ($option->implies ?? [] as $field => $value) {
                $target = $form->field((string) $field);
                if ($target === null || $target->type !== AttributeType::Select || $target->option((string) $value) === null
                    || $filled((string) $field) || isset($chosen[$field])) {
                    continue;
                }
                $chosen[(string) $field] = ['value' => (string) $value, 'source' => 'implied', 'from' => $key];
            }
        }

        return array_filter($chosen, static fn (array $suggestion, string $key): bool => $form->field($key)?->option($suggestion['value']) !== null, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  list<array{label: string, score: float|int, match?: float|int}>  $ranked
     * @return array{label: string, score: float}|null
     */
    private function confident(array $ranked): ?array
    {
        if ($ranked === []) {
            return null;
        }
        $top = (float) $ranked[0]['score'];
        $next = (float) ($ranked[1]['score'] ?? 0.0);
        // A reader that sends no match (an older one) is not held to it.
        $fits = (float) ($ranked[0]['match'] ?? 1.0) >= $this->minMatch;

        return $fits && $top >= $this->minConfidence && $top - $next >= $this->minMargin
            ? ['label' => (string) $ranked[0]['label'], 'score' => round($top, 4)]
            : null;
    }
}
