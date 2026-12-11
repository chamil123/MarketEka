<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A moderator's ready note to a seller (K-L-04, data/policy), in three languages. Read through
 * Catalogue\Contracts\CannedReplies; edited through CannedReplyEditor.
 *
 * @property int $id
 * @property string $key
 * @property string|null $rule_code null: offered with any rule
 * @property string $text_en
 * @property string $text_si
 * @property string $text_ta
 * @property int $position
 * @property string $status active or retired
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class CannedReply extends Model
{
    protected $table = 'canned_replies';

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
