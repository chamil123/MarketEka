<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\SynonymEditor;
use App\Modules\Catalogue\Contracts\SynonymScope;
use App\Modules\Catalogue\Events\SynonymsChanged;
use App\Modules\Catalogue\Models\SearchSynonym;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type SynonymData from SynonymEditor
 */
final class EloquentSynonymEditor implements SynonymEditor
{
    public function __construct(
        private readonly Markets $markets,
        private readonly CatalogueChanges $changes,
    ) {}

    public function table(TableQuery $query): TableResult
    {
        $groups = $this->groups();
        $query->applySearch($groups, ['term', 'equivalents']);

        if (($scope = SynonymScope::tryFrom((string) $query->filter('scope'))) !== null) {
            $groups->where('scope', $scope->value);
        }
        if (in_array($status = $query->filter('status'), ['active', 'retired'], true)) {
            $groups->where('status', $status);
        }
        $query->applySort($groups, ['term' => 'term', 'updated' => 'updated_at']);

        return $query->paginate($groups, self::data(...));
    }

    public function find(int $id): ?array
    {
        $group = $this->groups()->find($id);

        return $group === null ? null : self::data($group);
    }

    public function create(array $input, int $staffId): int
    {
        $data = $this->validated($input, null);
        $group = new SearchSynonym(['market_id' => $this->markets->default()->id, 'status' => 'active', ...$data]);
        $this->changes->save($group, 'synonym', $staffId);
        event(new SynonymsChanged);

        return $group->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $group = $this->groups()->findOrFail($id);
        $status = $this->changes->validate($input, ['status' => ['required', Rule::in(['active', 'retired'])]])['status'];
        $group->fill([...$this->validated($input, $group->id), 'status' => $status]);
        if ($group->isDirty()) {
            $this->changes->save($group, 'synonym', $staffId);
            event(new SynonymsChanged);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{term: string, equivalents: list<string>, scope: string}
     *
     * @throws ValidationException
     */
    private function validated(array $input, ?int $id): array
    {
        $line = static fn (mixed $text): string => Text::normalize(is_string($text) ? $text : '', singleLine: true);
        $input['term'] = $line($input['term'] ?? '');
        // One per line: blank lines, repeats and the term itself are dropped, not refused.
        $input['equivalents'] = array_values(array_filter(
            CatalogueChanges::lines(is_array($input['equivalents'] ?? null) ? $input['equivalents'] : []),
            static fn (mixed $word): bool => is_string($word) && mb_strtolower($word) !== mb_strtolower($input['term']),
        ));

        $data = $this->changes->validate($input, [
            'term' => ['required', 'string', 'max:96', Rule::unique('search_synonyms', 'term')->where('market_id', $this->markets->default()->id)->ignore($id)],
            'equivalents' => ['required', 'array', 'min:1', 'max:30'],
            'equivalents.*' => ['string', 'max:96'],
            'scope' => ['required', Rule::enum(SynonymScope::class)],
        ]);

        return [
            'term' => (string) $data['term'],
            'equivalents' => array_map(strval(...), (array) $data['equivalents']),
            'scope' => (string) $data['scope'],
        ];
    }

    /** @return Builder<SearchSynonym> */
    private function groups(): Builder
    {
        return SearchSynonym::query()->where('market_id', $this->markets->default()->id);
    }

    /** @return SynonymData */
    private static function data(SearchSynonym $group): array
    {
        return [
            'id' => $group->id,
            'term' => $group->term,
            'equivalents' => $group->equivalents,
            'scope' => $group->scope,
            'status' => $group->status,
            'updated_at' => $group->updated_at?->toIso8601ZuluString(),
        ];
    }
}
