<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A chat safety warning (K-4-05, data/policy). Read by other modules through
 * Catalogue\Contracts\ChatWarnings.
 *
 * @property int $id
 * @property string $key
 * @property string $shown_to both, buyer, seller or recipient
 * @property string $detect first, link or terms
 * @property string $text_en
 * @property string $text_si
 * @property string $text_ta
 * @property list<array{lang: string, term: string}> $terms
 * @property int $position
 * @property string $status active or retired
 */
final class ChatWarning extends Model
{
    protected $table = 'chat_warnings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'position' => 'integer'];
    }
}
