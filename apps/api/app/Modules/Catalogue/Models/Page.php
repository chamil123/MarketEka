<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A help page or the about page (K-4-21, data/policy). Read by the API through
 * Catalogue\Contracts\Pages; edited in the back office through PageEditor.
 *
 * @property int $id
 * @property string $key
 * @property string $group help or about
 * @property string $title_en
 * @property string $title_si
 * @property string $title_ta
 * @property string $summary_en
 * @property string $summary_si
 * @property string $summary_ta
 * @property string $body_en
 * @property string $body_si
 * @property string $body_ta
 * @property int $position
 * @property string $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Page extends Model
{
    protected $table = 'pages';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
