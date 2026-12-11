<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Models\ScreeningTerm;
use App\Shared\I18n\Text;
use RuntimeException;

/**
 * Loads the screening terms from data/policy/out/policy.json (K-0-14, K-2-17). Idempotent: a term
 * is matched by its rule, language and text; one that left the pack is retired, never deleted.
 */
final class ImportScreeningTerms
{
    /** How a term is written: English, romanised Sinhala or Tamil, Sinhala, Tamil. */
    private const array LANGUAGES = ['en', 'latn', 'si', 'ta'];

    public function __invoke(string $policyJson): ImportResult
    {
        $policy = json_decode((string) file_get_contents($policyJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($policy) || ! isset($policy['screening_terms']) || ! is_array($policy['screening_terms'])) {
            throw new RuntimeException("{$policyJson} has no screening_terms");
        }

        $result = new ImportResult('screening_terms');
        $key = static fn (string $code, string $lang, string $term): string => "{$code}|{$lang}|{$term}";
        /** @var array<string, ScreeningTerm> $existing */
        $existing = ScreeningTerm::query()->get()->keyBy(static fn (ScreeningTerm $t): string => $key($t->rule_code, $t->lang, $t->term))->all();
        $seen = [];

        foreach ($policy['screening_terms'] as $row) {
            $code = (string) ($row['rule_code'] ?? '');
            $lang = (string) ($row['lang'] ?? '');
            $term = Text::normalize((string) ($row['term'] ?? ''), singleLine: true);
            if (preg_match('/^[A-Z]\d{2}$/', $code) !== 1 || ! in_array($lang, self::LANGUAGES, true) || $term === '') {
                throw new RuntimeException("{$policyJson}: a screening term needs a rule code, a language (en, latn, si, ta) and a term");
            }
            // Latin letters are matched without case; Sinhala and Tamil have none.
            $term = $lang === 'en' || $lang === 'latn' ? mb_strtolower($term) : $term;
            $id = $key($code, $lang, $term);
            if (isset($seen[$id])) {
                continue;
            }

            $model = $existing[$id] ?? new ScreeningTerm(['rule_code' => $code, 'lang' => $lang, 'term' => $term]);
            $model->status = 'active';
            $wasCreated = ! $model->exists;
            $wasChanged = $model->isDirty();
            $model->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$id] = true;
        }

        foreach ($existing as $id => $model) {
            if (! isset($seen[$id]) && $model->status !== 'retired') {
                $model->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }
}
