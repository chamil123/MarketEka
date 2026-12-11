<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Shared\Audit\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One row of the consent ledger (11 §3, PDPA): what a member agreed to or withdrew, which version
 * of a document, where and when. Append-only: a withdrawal is a new row with granted = false.
 * Kept for the life of the account plus six years [A].
 *
 * @property int $id
 * @property int $user_id
 * @property ConsentPurpose $purpose
 * @property int|null $document_id
 * @property bool $granted
 * @property string $channel
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class Consent extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('The consent ledger is append-only: record a new row instead.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => ConsentPurpose::class,
            'document_id' => 'integer',
            'granted' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
