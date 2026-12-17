<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\VerificationRejection;
use App\Modules\Identity\Contracts\VerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A business's papers, or a member's identity paper (K-5-10), and staff's decision (K-5-01; 11 §3).
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property string $type business or identity (K-5-10)
 * @property int|null $business_id
 * @property string $subject_name
 * @property VerificationDocument $document_type
 * @property string|null $document_last4
 * @property list<array{key: string, state: 'processing'|'ready'|'failed'}> $documents
 * @property VerificationStatus $status
 * @property VerificationRejection|null $rejection_reason
 * @property string|null $note
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $documents_deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class UserVerification extends Model
{
    public const string BUSINESS = 'business';

    public const string IDENTITY = 'identity';

    protected $table = 'user_verifications';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $verification): void {
            $verification->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'business_id' => 'integer', 'reviewed_by' => 'integer',
            'document_type' => VerificationDocument::class,
            'status' => VerificationStatus::class,
            'rejection_reason' => VerificationRejection::class,
            'documents' => 'array',
            'reviewed_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'documents_deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
