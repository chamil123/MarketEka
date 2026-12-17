<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Models\ImportJob;
use App\Modules\Business\Models\ImportRow;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\BulkColumn;
use App\Modules\Listings\Contracts\BulkDrafts;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stock file a team member uploaded (K-5-06): where its ads go, how its rows fared, and, when
 * its rows are loaded, each row with what to fix or the draft made from it.
 *
 * @mixin ImportJob
 */
final class ImportJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ImportJob $job */
        $job = $this->resource;
        $locale = Locale::current();
        $rules = app(Categories::class)->postingById($job->category_id);

        return [
            'id' => (string) $job->public_id,
            'file_name' => (string) $job->file_name,
            /** @var 'csv'|'xlsx' */
            'format' => (string) $job->format,
            'category' => [
                'slug' => (string) ($rules->slug ?? ''),
                /** @var list<string> Names from the top category down: ["Vehicles", "Cars"]. */
                'path' => array_map('strval', $rules?->pathIn($locale) ?? []),
            ],
            'ad_type' => $job->ad_type,
            /** @var 'checked'|'imported' checked: read and checked, nothing made yet; imported: its right rows became drafts. */
            'status' => (string) $job->status,
            // Rows in the file, the headings not counted.
            'total' => (int) $job->total,
            // Rows that passed the check; once imported, the same as `created`.
            'ready' => (int) $job->ready,
            // Rows with something to fix: no draft is made of them.
            'failed' => (int) $job->failed,
            // Drafts made.
            'created' => (int) $job->created,
            /** @var list<string> Headings of the file that name no column: those columns were not read. */
            'ignored_columns' => array_map('strval', $job->ignored_columns ?? []),
            'uploaded_at' => $job->created_at?->toIso8601ZuluString(),
            'imported_at' => $job->imported_at?->toIso8601ZuluString(),
            /** @var list<array{line: int, title: string, ok: bool, errors: list<array{column: string, label: string, message: string}>, draft: string|null}>|null The rows, by their line in the file (the headings are line 1): the title as written, what to fix in which column (in the language of the upload), and the draft made from it (GET /posting/drafts/{id}). Null in a list of files; a file's rows are deleted 30 days after the upload, and then this is empty. */
            'rows' => $job->relationLoaded('rows') ? self::rows($job, $locale) : null,
        ];
    }

    /**
     * @return list<array{line: int, title: string, ok: bool, errors: list<array{column: string, label: string, message: string}>, draft: string|null}>
     */
    private static function rows(ImportJob $job, Locale $locale): array
    {
        $labels = [];
        $slug = app(Categories::class)->postingById($job->category_id)?->slug;
        try {
            foreach ($slug === null ? [] : app(BulkDrafts::class)->columns($slug, $job->ad_type, $locale) as $column) {
                /** @var BulkColumn $column */
                $labels[$column->key] = $column->label;
            }
        } catch (ApiException) {
            // The category closed since: the columns keep their keys.
        }

        return array_values($job->rows->map(static function (ImportRow $row) use ($labels): array {
            $errors = [];
            foreach ($row->errors ?? [] as $column => $message) {
                $errors[] = ['column' => (string) $column, 'label' => (string) ($labels[$column] ?? $column), 'message' => (string) $message];
            }

            return [
                'line' => (int) $row->line,
                'title' => Text::truncate((string) ($row->cells['title'] ?? ''), 80),
                'ok' => $errors === [],
                'errors' => $errors,
                'draft' => $row->draft_ref === null ? null : (string) $row->draft_ref,
            ];
        })->all());
    }
}
