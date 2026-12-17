<?php

declare(strict_types=1);

namespace App\Modules\AI\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One AI run (11 §12). For task `draft` (D29) `output` is:
 *
 *     { "photos": 3,
 *       "fields": { "vehicle_brand": { "value": "toyota", "score": 0.83, "source": "photo" },
 *                   "fuel": { "value": "hybrid", "source": "implied", "from": "vehicle_model" } },
 *       "outcome": { "vehicle_brand": "accepted", "fuel": "edited" } }
 *
 * @property int $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $task
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cost_micro_usd
 * @property array{photos?: int, fields?: array<string, array{value: string, source: string, score?: float, from?: string}>, outcome?: array<string, string>} $output
 * @property string|null $confidence
 * @property string|null $human_outcome accepted, edited or rejected
 * @property CarbonImmutable|null $created_at
 */
final class AiResult extends Model
{
    public const string SUBJECT_DRAFT = 'draft';

    public const string TASK_DRAFT = 'draft';

    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_micro_usd' => 'integer',
            'output' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** The newest run for a draft. */
    public static function latestForDraft(string $draftPublicId): ?self
    {
        return self::query()->where('subject_type', self::SUBJECT_DRAFT)->where('subject_id', $draftPublicId)
            ->where('task', self::TASK_DRAFT)->orderByDesc('id')->first();
    }
}
