<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Field types the posting form and the filters are generated from (07 §2.2).
 */
enum AttributeType: string
{
    case Select = 'select';
    case Multiselect = 'multiselect';
    case DependentSelect = 'dependent_select';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Year = 'year';
    case Boolean = 'boolean';
    case Text = 'text';
    case Date = 'date';
    case Location = 'location';
}
