<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One version of the terms of use or the privacy notice (K-1-13). A published version never
 * changes, because consents point at it as proof of what was accepted; a change is a new version.
 *
 * @property int $id
 * @property LegalDocumentKind $kind
 * @property int $version
 * @property string $status
 * @property string $title_en
 * @property string $title_si
 * @property string $title_ta
 * @property string $body_en
 * @property string $body_si
 * @property string $body_ta
 * @property string|null $summary_en
 * @property string|null $summary_si
 * @property string|null $summary_ta
 * @property int $created_by
 * @property int $updated_by
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property CarbonImmutable|null $updated_at
 */
final class LegalDocument extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(static function (self $document): void {
            if ($document->getOriginal('status') === 'published') {
                throw new LogicException('A published version of a legal document cannot change: draft a new version.');
            }
        });
        self::deleting(static function (): never {
            throw new LogicException('Legal documents are kept: consents point at them.');
        });
    }

    /** The version members are asked to accept now, if one is published. */
    public static function current(LegalDocumentKind $kind): ?self
    {
        return self::query()->where('kind', $kind->value)->where('status', 'published')->orderByDesc('version')->first();
    }

    public function text(string $field, Locale $locale): ?string
    {
        $value = $this->getAttribute("{$field}_{$locale->value}");

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LegalDocumentKind::class,
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'published_by' => 'integer',
            'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
