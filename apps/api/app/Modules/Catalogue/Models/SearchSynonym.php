<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of the search synonym dictionary (K-3-04). Read by Search through
 * Catalogue\Contracts\SearchSynonyms, edited through SynonymEditor.
 *
 * @property int $id
 * @property int $market_id
 * @property string $term
 * @property list<string> $equivalents
 * @property string $scope category, general, brand, model or place
 * @property string $status active or retired
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class SearchSynonym extends Model
{
    protected $table = 'search_synonyms';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            // Unescaped, so Sinhala and Tamil words stay readable and searchable in the column.
            'equivalents' => 'json:unicode',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
