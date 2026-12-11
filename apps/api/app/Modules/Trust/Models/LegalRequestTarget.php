<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\LegalTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a legal request names (K-4-20), and what was done to it: an ad taken down (the takedown
 * log) or a copy of a member's data prepared for the authority.
 *
 * @property int $id
 * @property int $legal_request_id
 * @property LegalTarget $target_type
 * @property int $target_id
 * @property string $reference the public reference staff entered
 * @property CarbonImmutable|null $acted_at
 * @property int|null $acted_by
 * @property int|null $data_request_id the copy for the authority (Shared's data_requests)
 * @property CarbonImmutable $created_at
 */
final class LegalRequestTarget extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'legal_request_targets';

    protected $guarded = ['id'];

    /** @return BelongsTo<LegalRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(LegalRequest::class, 'legal_request_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legal_request_id' => 'integer', 'target_type' => LegalTarget::class, 'target_id' => 'integer',
            'acted_by' => 'integer', 'data_request_id' => 'integer',
            'acted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }
}
