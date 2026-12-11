<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\PageEditor;
use App\Modules\Catalogue\Contracts\PageGroup;
use App\Modules\Catalogue\Models\Page;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type PageData from PageEditor
 */
final class EloquentPageEditor implements PageEditor
{
    /** The page's address: lower-case letters, digits and hyphens, as data/policy writes them. */
    private const string KEY = '/^[a-z][a-z0-9-]{1,39}$/';

    public function __construct(private readonly CatalogueChanges $changes) {}

    public function table(TableQuery $query): TableResult
    {
        $pages = Page::query();
        $query->applySearch($pages, ['key', 'title_en', 'title_si', 'title_ta']);

        if (($group = PageGroup::tryFrom((string) $query->filter('group'))) !== null) {
            $pages->where('group', $group->value);
        }
        if (in_array($status = $query->filter('status'), ['active', 'retired'], true)) {
            $pages->where('status', $status);
        }
        $query->applySort($pages, ['position' => 'position', 'updated' => 'updated_at']);

        return $query->paginate($pages, self::data(...));
    }

    public function find(int $id): ?array
    {
        $page = Page::query()->find($id);

        return $page === null ? null : self::data($page);
    }

    public function create(array $input, int $staffId): int
    {
        $input['key'] = strtolower(trim(is_string($input['key'] ?? null) ? $input['key'] : ''));
        $key = $this->changes->validate($input, [
            'key' => ['required', 'string', 'regex:'.self::KEY, Rule::unique('pages', 'key')],
        ])['key'];

        $page = new Page(['key' => (string) $key, 'group' => PageGroup::Help->value, 'status' => 'active', ...$this->texts($input)]);
        $this->changes->save($page, 'page', $staffId);

        return $page->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $page = Page::query()->findOrFail($id);
        $status = $this->changes->validate($input, ['status' => ['required', Rule::in(['active', 'retired'])]])['status'];

        // The about page is the site's own page, linked from every page's foot: it stays.
        if ($page->group === PageGroup::About->value && $status !== 'active') {
            throw ValidationException::withMessages(['status' => __('catalogue::editor.page_stays')]);
        }

        $page->fill([...$this->texts($input), 'status' => $status]);
        $this->changes->save($page, 'page', $staffId);
    }

    /**
     * Titles and summaries on one line; the body keeps its lines, tidied (Text::normalize).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function texts(array $input): array
    {
        $rules = ['position' => ['required', 'integer', 'min:0', 'max:999']];
        foreach (Locale::codes() as $code) {
            foreach (['title' => 160, 'summary' => 300, 'body' => 20000] as $field => $max) {
                $name = "{$field}_{$code}";
                $input[$name] = Text::normalize(is_string($input[$name] ?? null) ? $input[$name] : '', singleLine: $field !== 'body');
                $rules[$name] = ['required', 'string', "max:{$max}"];
            }
        }

        $data = $this->changes->validate($input, $rules);
        $data['position'] = (int) $data['position'];

        return $data;
    }

    /** @return PageData */
    private static function data(Page $page): array
    {
        return [
            'id' => $page->id,
            'key' => $page->key,
            'group' => $page->group,
            'title_en' => $page->title_en,
            'title_si' => $page->title_si,
            'title_ta' => $page->title_ta,
            'summary_en' => $page->summary_en,
            'summary_si' => $page->summary_si,
            'summary_ta' => $page->summary_ta,
            'body_en' => $page->body_en,
            'body_si' => $page->body_si,
            'body_ta' => $page->body_ta,
            'position' => $page->position,
            'status' => $page->status,
            'updated_at' => $page->updated_at?->toIso8601ZuluString(),
        ];
    }
}
