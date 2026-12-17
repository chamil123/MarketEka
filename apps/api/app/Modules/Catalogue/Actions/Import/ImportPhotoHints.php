<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Shared\Support\Csv;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads only what a photo can say and what follows from an option (D29): `attributes.vision_prompt`
 * and `attribute_options.implies`, from data/catalogue/out. `catalogue:import` fills both with
 * everything else; this runs on its own (`catalogue:vision`) after staff have edited the catalogue,
 * because the back office does not edit these two columns: it creates, changes and retires nothing
 * else, and fields or options the pack does not know (staff added them) keep what they have.
 *
 * The pack's build checks the values; prompt() and implies() check their shape again for both imports.
 */
final class ImportPhotoHints
{
    private const string KEY = '/^[a-z0-9_]+$/';

    /**
     * @return array{attributes: ImportResult, attribute_options: ImportResult}
     */
    public function __invoke(string $catalogueDir): array
    {
        $results = ['attributes' => new ImportResult('attributes'), 'attribute_options' => new ImportResult('attribute_options')];

        DB::transaction(function () use ($catalogueDir, $results): void {
            /** @var array<string, Attribute> $attributes */
            $attributes = Attribute::query()->get()->keyBy('key')->all();
            foreach (Csv::read("{$catalogueDir}/attributes.csv") as $row) {
                if (isset($attributes[$row['key']])) {
                    self::save($results['attributes'], $attributes[$row['key']], ['vision_prompt' => self::prompt($row)]);
                }
            }

            /** @var array<string, AttributeOption> $options "attributeId:value" */
            $options = [];
            foreach (AttributeOption::query()->get() as $option) {
                $options[$option->attribute_id.':'.$option->value] = $option;
            }
            foreach (Csv::read("{$catalogueDir}/options.csv") as $row) {
                $option = $options[($attributes[$row['attribute']]->id ?? 0).':'.$row['key']] ?? null;
                if ($option !== null) {
                    self::save($results['attribute_options'], $option, ['implies' => self::implies($row)]);
                }
            }
        });

        return $results;
    }

    /**
     * The photo reader's sentence of an attributes.csv row: English, one "{}" for the option's
     * name, at most 120 characters; null when the field is not read from photos.
     *
     * @param  array<string, string>  $row
     */
    public static function prompt(array $row): ?string
    {
        $prompt = trim($row['vision_prompt'] ?? '');
        if ($prompt === '') {
            return null;
        }
        if (substr_count($prompt, '{}') !== 1 || strlen($prompt) > 120 || ! mb_check_encoding($prompt, 'ASCII')) {
            throw new RuntimeException("attribute {$row['key']}: vision_prompt must be English, with one {} and at most 120 characters");
        }

        return $prompt;
    }

    /**
     * The values that follow from an options.csv row's option: field key => option value.
     *
     * @param  array<string, string>  $row
     * @return array<string, string>|null
     */
    public static function implies(array $row): ?array
    {
        $json = $row['implies'] ?? '';
        if ($json === '') {
            return null;
        }

        $values = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $where = "option {$row['attribute']}.{$row['key']}";
        if (! is_array($values) || $values === [] || array_is_list($values)) {
            throw new RuntimeException("{$where}: implies must map field keys to option values");
        }
        $implies = [];
        foreach ($values as $field => $value) {
            if (! is_string($value) || preg_match(self::KEY, (string) $field) !== 1 || preg_match(self::KEY, $value) !== 1) {
                throw new RuntimeException("{$where}: implies must map field keys to option values");
            }
            $implies[(string) $field] = $value;
        }

        return $implies;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function save(ImportResult $result, Attribute|AttributeOption $model, array $values): void
    {
        $model->fill($values);
        $wasChanged = $model->isDirty();
        $model->save();
        $result->count(false, $wasChanged);
    }
}
