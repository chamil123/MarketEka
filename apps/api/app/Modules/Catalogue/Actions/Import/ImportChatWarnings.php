<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Contracts\ChatWarningAudience;
use App\Modules\Catalogue\Contracts\ChatWarningDetect;
use App\Modules\Catalogue\Models\ChatWarning;
use App\Shared\I18n\Text;
use RuntimeException;

/**
 * Loads the chat's safety warnings from data/policy/out/policy.json (K-4-05). Idempotent: a
 * warning is matched by its key; one that left the pack is retired, never deleted, because
 * messages keep the keys of the warnings they set off.
 */
final class ImportChatWarnings
{
    private const array LANGUAGES = ['en', 'latn', 'si', 'ta'];

    public function __invoke(string $policyJson): ImportResult
    {
        $policy = json_decode((string) file_get_contents($policyJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($policy) || ! isset($policy['chat_warnings']) || ! is_array($policy['chat_warnings'])) {
            throw new RuntimeException("{$policyJson} has no chat_warnings");
        }

        $result = new ImportResult('chat_warnings');
        /** @var array<string, ChatWarning> $existing */
        $existing = ChatWarning::query()->get()->keyBy('key')->all();
        $seen = [];

        foreach (array_values($policy['chat_warnings']) as $position => $row) {
            $key = (string) ($row['key'] ?? '');
            $shownTo = ChatWarningAudience::tryFrom((string) ($row['shown_to'] ?? ''));
            $detect = ChatWarningDetect::tryFrom((string) ($row['detect'] ?? ''));
            $texts = array_map(static fn (string $lang): string => Text::normalize((string) ($row["text_{$lang}"] ?? '')), ['en' => 'en', 'si' => 'si', 'ta' => 'ta']);
            if (preg_match('/^[a-z_]{2,32}$/', $key) !== 1 || $shownTo === null || $detect === null || in_array('', $texts, true)) {
                throw new RuntimeException("{$policyJson}: a chat warning needs a key, shown_to, detect and its text in en, si and ta");
            }

            $model = $existing[$key] ?? new ChatWarning(['key' => $key]);
            $model->fill([
                'shown_to' => $shownTo->value,
                'detect' => $detect->value,
                'text_en' => $texts['en'],
                'text_si' => $texts['si'],
                'text_ta' => $texts['ta'],
                'terms' => self::terms($policyJson, $key, $detect, $row['terms'] ?? []),
                'position' => $position,
                'status' => 'active',
            ]);
            $wasCreated = ! $model->exists;
            $wasChanged = $model->isDirty();
            $model->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$key] = true;
        }

        foreach ($existing as $key => $model) {
            if (! isset($seen[$key]) && $model->status !== 'retired') {
                $model->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }

    /**
     * The trigger words as the matcher reads them: normalised, Latin ones in lower case.
     *
     * @return list<array{lang: string, term: string}>
     */
    private static function terms(string $policyJson, string $key, ChatWarningDetect $detect, mixed $rows): array
    {
        $terms = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $lang = (string) ($row['lang'] ?? '');
            $term = Text::normalize((string) ($row['term'] ?? ''), singleLine: true);
            if (! in_array($lang, self::LANGUAGES, true) || $term === '') {
                throw new RuntimeException("{$policyJson}: chat warning {$key} has a term without a language (en, latn, si, ta) or words");
            }
            $term = $lang === 'en' || $lang === 'latn' ? mb_strtolower($term) : $term;
            $terms[] = ['lang' => $lang, 'term' => $term];
        }
        if (($detect === ChatWarningDetect::Terms) !== ($terms !== [])) {
            throw new RuntimeException("{$policyJson}: chat warning {$key} has terms exactly when it is found by terms");
        }

        return $terms;
    }
}
