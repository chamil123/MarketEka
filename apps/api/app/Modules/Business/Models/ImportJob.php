<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A stock file a team member uploaded (K-5-06, LST-12): its category and kind of ad, and how its
 * rows fared. Checked first; its right rows become drafts when the member says so.
 *
 * @property int $id
 * @property string $public_id
 * @property int $business_id
 * @property int $user_id
 * @property int $category_id
 * @property AdType $ad_type
 * @property string $file_name
 * @property string $format csv or xlsx
 * @property string $status checked or imported
 * @property int $total
 * @property int $ready
 * @property int $failed
 * @property int $created
 * @property list<string>|null $ignored_columns
 * @property CarbonImmutable|null $imported_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, ImportRow> $rows
 */
final class ImportJob extends Model
{
    public const string CHECKED = 'checked';

    public const string IMPORTED = 'imported';

    protected $table = 'import_jobs';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $job): void {
            $job->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'import_job_id')->orderBy('line');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_id' => 'integer', 'user_id' => 'integer', 'category_id' => 'integer', 'ad_type' => AdType::class,
            'total' => 'integer', 'ready' => 'integer', 'failed' => 'integer', 'created' => 'integer',
            'ignored_columns' => 'json:unicode', 'imported_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
