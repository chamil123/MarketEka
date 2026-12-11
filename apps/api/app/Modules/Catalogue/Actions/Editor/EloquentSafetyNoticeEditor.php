<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\SafetyNoticeEditor;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\SafetyNotice;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type SafetyNoticeData from SafetyNoticeEditor
 */
final class EloquentSafetyNoticeEditor implements SafetyNoticeEditor
{
    public function __construct(private readonly CatalogueChanges $changes) {}

    public function table(TableQuery $query): TableResult
    {
        $notices = SafetyNotice::query();
        $query->applySearch($notices, ['key', 'title_en', 'title_si', 'title_ta']);
        $query->applySort($notices, ['key' => 'key', 'updated' => 'updated_at']);

        return $query->paginate($notices, self::data(...));
    }

    public function find(int $id): ?array
    {
        $notice = SafetyNotice::query()->find($id);

        return $notice === null ? null : self::data($notice);
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $notice = SafetyNotice::query()->findOrFail($id);

        $rules = [];
        foreach (Locale::codes() as $code) {
            foreach (['title' => 120, 'short' => 400] as $field => $max) {
                $name = "{$field}_{$code}";
                $input[$name] = Text::normalize(is_string($input[$name] ?? null) ? $input[$name] : '', singleLine: true);
                $rules[$name] = ['required', 'string', "max:{$max}"];
            }
            // One item per line: blank lines are dropped, not refused.
            $name = "checklist_{$code}";
            $input[$name] = array_values(array_filter(
                array_map(static fn (mixed $item): string => Text::normalize(is_string($item) ? $item : '', singleLine: true), is_array($input[$name] ?? null) ? $input[$name] : []),
                static fn (string $item): bool => $item !== '',
            ));
            $rules[$name] = ['required', 'array', 'min:1', 'max:12'];
            $rules["{$name}.*"] = ['string', 'max:300'];
        }
        $data = $this->changes->validate($input, $rules);

        $count = count((array) $data['checklist_en']);
        foreach (Locale::codes() as $code) {
            if (count((array) $data["checklist_{$code}"]) !== $count) {
                throw ValidationException::withMessages(["checklist_{$code}" => __('catalogue::editor.checklist_count', ['count' => $count])]);
            }
        }

        $notice->fill($data);
        $this->changes->save($notice, 'safety_notice', $staffId);
    }

    /** @return SafetyNoticeData */
    private static function data(SafetyNotice $notice): array
    {
        $list = static fn (mixed $items): array => array_values(array_map(strval(...), is_array($items) ? $items : []));

        return [
            'id' => $notice->id,
            'key' => $notice->key,
            'title_en' => (string) $notice->title_en,
            'title_si' => (string) $notice->title_si,
            'title_ta' => (string) $notice->title_ta,
            'short_en' => $notice->short_en,
            'short_si' => $notice->short_si,
            'short_ta' => $notice->short_ta,
            'checklist_en' => $list($notice->checklist_en),
            'checklist_si' => $list($notice->checklist_si),
            'checklist_ta' => $list($notice->checklist_ta),
            'status' => $notice->status,
            // How many categories show it on their ads.
            'categories' => Category::query()->where('safety_notice_id', $notice->id)->count(),
            'updated_at' => $notice->updated_at?->toIso8601ZuluString(),
        ];
    }
}
