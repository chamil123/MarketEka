<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a stock file (K-5-06): its cells by column key, what to fix in which column (null
 * when it is right), and the draft made from it.
 *
 * @property int $id
 * @property int $import_job_id
 * @property int $line the line's number in the file, the headings being line 1
 * @property array<string, string> $cells
 * @property array<string, string>|null $errors
 * @property string|null $draft_ref
 * @property CarbonImmutable|null $created_at
 */
final class ImportRow extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'import_rows';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'import_job_id' => 'integer', 'line' => 'integer', 'cells' => 'json:unicode', 'errors' => 'json:unicode',
            'created_at' => 'immutable_datetime',
        ];
    }
}
