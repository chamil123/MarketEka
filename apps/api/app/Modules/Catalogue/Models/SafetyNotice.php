<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Safety advice shown on ad pages and in the safety centre (data/policy).
 *
 * @property int $id
 * @property string $key
 * @property string|null $title_en the heading of its page in the safety centre (K-4-10)
 * @property string|null $title_si
 * @property string|null $title_ta
 * @property string $short_en
 * @property string $short_si
 * @property string $short_ta
 * @property list<string> $checklist_en
 * @property list<string> $checklist_si
 * @property list<string> $checklist_ta
 * @property string $status
 */
final class SafetyNotice extends Model
{
    protected $table = 'safety_notices';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checklist_en' => 'array',
            'checklist_si' => 'array',
            'checklist_ta' => 'array',
        ];
    }
}
