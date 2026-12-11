<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A word that holds an ad for review (K-2-17, data/policy). Read by other modules through
 * Catalogue\Contracts\ScreeningTerms.
 *
 * @property int $id
 * @property string $rule_code
 * @property string $lang en, latn, si or ta
 * @property string $term
 * @property string $status active or retired
 */
final class ScreeningTerm extends Model
{
    protected $table = 'screening_terms';

    protected $guarded = ['id'];
}
