<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

/**
 * The copy of a member's data as spreadsheets (K-4-18), beside the JSON: one CSV file for each
 * section, a row for each item. A list of items inside an item (a conversation's messages) gets
 * its own file, each row starting with the id of the item it belongs to. Other nested values are
 * written as JSON in their cell; an empty list leaves its cell empty.
 *
 * Files start with a byte order mark, so spreadsheet programs read Sinhala and Tamil as UTF-8.
 * A text cell that a spreadsheet would run as a formula (it starts with =, +, -, @, a tab or a
 * return) is written with a leading apostrophe: the copy holds messages others wrote.
 */
final class CsvTables
{
    private const string BOM = "\u{FEFF}";

    /**
     * @param  array<string, mixed>  $sections  the document's sections, by name
     * @return array<string, string> CSV text by file name (`ads.csv`, `conversations.messages.csv`)
     */
    public static function of(array $sections): array
    {
        $files = [];
        foreach ($sections as $name => $value) {
            if (! is_array($value) || $value === []) {
                continue;
            }
            $rows = array_is_list($value) ? $value : [$value];
            self::table((string) $name, $rows, null, $files);
        }

        return $files;
    }

    /**
     * @param  list<mixed>  $items
     * @param  array{column: string, ids: list<string>}|null  $parent
     * @param  array<string, string>  $files
     */
    private static function table(string $name, array $items, ?array $parent, array &$files): void
    {
        /** @var list<string> $columns */
        $columns = $parent === null ? [] : [$parent['column']];
        /** @var array<string, list<mixed>> $children items of nested lists, by key */
        $children = [];
        /** @var array<string, list<string>> $childParents */
        $childParents = [];
        $rows = [];

        foreach ($items as $index => $item) {
            $item = is_array($item) && ! array_is_list($item) ? $item : ['value' => $item];
            $id = isset($item['id']) && is_scalar($item['id']) ? (string) $item['id'] : (string) ($index + 1);
            $row = $parent === null ? [] : [$parent['column'] => $parent['ids'][$index]];
            foreach ($item as $key => $value) {
                $key = (string) $key;
                if ($value === []) {
                    continue; // an empty list: nothing to write
                }
                if (is_array($value) && array_is_list($value) && is_array($value[0]) && ! array_is_list($value[0])) {
                    foreach ($value as $child) {
                        $children[$key][] = $child;
                        $childParents[$key][] = $id;
                    }

                    continue;
                }
                if (! in_array($key, $columns, true)) {
                    $columns[] = $key;
                }
                $row[$key] = $value;
            }
            $rows[] = $row;
        }

        $lines = [self::line($columns)];
        foreach ($rows as $row) {
            $lines[] = self::line(array_map(static fn (string $column): mixed => $row[$column] ?? null, $columns));
        }
        $files["{$name}.csv"] = self::BOM.implode("\r\n", $lines)."\r\n";

        $singular = str_ends_with($name, 's') ? substr($name, 0, -1) : $name;
        foreach ($children as $key => $childItems) {
            self::table("{$name}.{$key}", $childItems, ['column' => "{$singular}_id", 'ids' => $childParents[$key]], $files);
        }
    }

    /**
     * @param  list<mixed>  $cells
     */
    private static function line(array $cells): string
    {
        return implode(',', array_map(self::cell(...), $cells));
    }

    private static function cell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string) $value,
            is_string($value) => preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };

        return preg_match('/[",\r\n]/', $text) === 1 || $text !== trim($text) ? '"'.str_replace('"', '""', $text).'"' : $text;
    }
}
