<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A member's request for a copy of their data or to close their account (11 §13, K-4-18).
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property DataRequestType $type
 * @property DataRequestStatus $status
 * @property Locale $locale
 * @property string $source member or staff
 * @property int|null $staff_id
 * @property string|null $note
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $file_key
 * @property int|null $file_bytes
 * @property CarbonImmutable|null $file_expires_at
 * @property CarbonImmutable|null $downloaded_at
 * @property array<string, int>|null $summary
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class DataRequest extends Model
{
    public const string FROM_MEMBER = 'member';

    public const string FROM_STAFF = 'staff';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $request): void {
            $request->public_id ??= (string) Str::ulid();
        });
    }

    /** The copy can be downloaded now. */
    public function ready(): bool
    {
        return $this->type->isCopy() && $this->status === DataRequestStatus::Done
            && $this->file_key !== null && $this->file_expires_at?->isFuture() === true;
    }

    /** Still open after its due date. */
    public function overdue(): bool
    {
        return $this->status === DataRequestStatus::Open && $this->due_at->isPast();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DataRequestType::class,
            'status' => DataRequestStatus::class,
            'locale' => Locale::class,
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'file_expires_at' => 'immutable_datetime',
            'downloaded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'summary' => 'array',
            'file_bytes' => 'integer',
        ];
    }
}
