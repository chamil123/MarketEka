<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use XMLReader;
use ZipArchive;

/**
 * Reads a stock file's table (K-5-06): a CSV file (UTF-8; commas, semicolons or tabs) or the
 * first sheet of an Excel workbook (.xlsx). Every cell comes back as text, empty lines are left
 * out, and each row keeps the number of its line in the file.
 *
 * An .xlsx file is a ZIP of XML parts; only the first sheet's cells and the shared texts are
 * read, with PHP's own ZipArchive and XMLReader: no formulas are run, nothing outside the file is
 * fetched, and a workbook that unpacks to more than `MAX_UNPACKED` bytes is refused. A date typed
 * in Excel arrives as Excel's day number [A]: dates are best written as text (2026-12-31).
 *
 * `read()` returns null when the file is not a table it can read.
 */
final class SheetReader
{
    private const int MAX_UNPACKED = 20 * 1024 * 1024;

    /**
     * @return array{headings: list<string>, rows: array<int, list<string>>, more: bool}|null rows by line number; `more`: lines beyond `$maxRows` were left out
     */
    public function read(string $path, string $format, int $maxRows): ?array
    {
        $lines = $format === 'xlsx' ? $this->xlsx($path, $maxRows + 2) : $this->csv($path, $maxRows + 2);
        if ($lines === null) {
            return null;
        }

        $headings = null;
        $rows = [];
        $more = false;
        foreach ($lines as $number => $cells) {
            $cells = array_map(static fn (string $cell): string => trim($cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($headings === null) {
                $headings = $cells;

                continue;
            }
            if (count($rows) >= $maxRows) {
                $more = true;
                break;
            }
            $rows[$number] = $cells;
        }

        return $headings === null ? null : ['headings' => $headings, 'rows' => $rows, 'more' => $more];
    }

    /**
     * @return array<int, list<string>>|null cells by line number, from 1
     */
    private function csv(string $path, int $maxLines): ?array
    {
        $text = @file_get_contents($path);
        if (! is_string($text) || $text === '') {
            return null;
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        // Excel's "Unicode text" is UTF-16; everything else must already be UTF-8.
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            return null;
        }

        $first = strtok($text, "\r\n") ?: '';
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                $delimiter = $candidate;
            }
        }

        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            return null;
        }
        fwrite($stream, $text);
        rewind($stream);
        $lines = [];
        $number = 0;
        while (count($lines) < $maxLines && ($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $number++;
            $lines[$number] = array_map(static fn (mixed $cell): string => (string) $cell, $cells);
        }
        fclose($stream);

        return $lines;
    }

    /**
     * @return array<int, list<string>>|null
     */
    private function xlsx(string $path, int $maxLines): ?array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            $unpacked = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $unpacked += (int) ($zip->statIndex($i)['size'] ?? 0);
            }
            if ($unpacked > self::MAX_UNPACKED) {
                return null;
            }

            $sheet = $this->firstSheet($zip);
            $xml = $sheet === null ? false : $zip->getFromName($sheet);
            if (! is_string($xml)) {
                return null;
            }
            $shared = $this->sharedTexts($zip);

            return $this->sheetLines($xml, $shared, $maxLines);
        } finally {
            $zip->close();
        }
    }

    /** The first sheet's part, as the workbook orders its sheets. */
    private function firstSheet(ZipArchive $zip): ?string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $relations = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (is_string($workbook) && is_string($relations)
            && preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $workbook, $sheet) === 1
            && preg_match('/<Relationship\b(?=[^>]*\bId="'.preg_quote($sheet[1], '/').'")[^>]*\bTarget="([^"]+)"/', $relations, $target) === 1) {
            $part = str_starts_with($target[1], '/') ? ltrim($target[1], '/') : 'xl/'.$target[1];
            if ($zip->locateName($part) !== false) {
                return $part;
            }
        }

        return $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
    }

    /**
     * @return list<string>
     */
    private function sharedTexts(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($xml)) {
            return [];
        }
        $reader = new XMLReader;
        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            return [];
        }
        $texts = [];
        $current = null;
        $phonetic = false;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') {
                    $current = '';
                } elseif ($reader->localName === 'rPh') {
                    $phonetic = true;
                } elseif ($reader->localName === 't' && $current !== null && ! $phonetic) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'si' && $current !== null) {
                    $texts[] = $current;
                    $current = null;
                } elseif ($reader->localName === 'rPh') {
                    $phonetic = false;
                }
            }
        }
        $reader->close();

        return $texts;
    }

    /**
     * @param  list<string>  $shared
     * @return array<int, list<string>>|null
     */
    private function sheetLines(string $xml, array $shared, int $maxLines): ?array
    {
        $reader = new XMLReader;
        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            return null;
        }
        $lines = [];
        $line = 0;
        $cells = [];
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $line = (int) ($reader->getAttribute('r') ?? $line + 1);
                $cells = [];
                if ($reader->isEmptyElement) {
                    continue;
                }
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'c') {
                $column = self::column((string) $reader->getAttribute('r'), count($cells));
                $type = (string) $reader->getAttribute('t');
                $value = $reader->isEmptyElement ? '' : self::cell($reader, $type, $shared);
                // Columns left empty in the file are filled so every cell keeps its place.
                while (count($cells) < $column) {
                    $cells[] = '';
                }
                $cells[$column] = $value;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                $lines[$line] = array_values($cells);
                if (count($lines) >= $maxLines) {
                    break;
                }
            }
        }
        $reader->close();

        return $lines;
    }

    /**
     * The text of the cell the reader stands on, reading to its end.
     *
     * @param  list<string>  $shared
     */
    private static function cell(XMLReader $reader, string $type, array $shared): string
    {
        $value = '';
        $text = '';
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'c') {
                break;
            }
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'v') {
                $value = $reader->readString();
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                $text .= $reader->readString();
            }
        }

        return match ($type) {
            's' => $shared[(int) $value] ?? '',
            'inlineStr' => $text,
            'b' => $value === '1' ? 'yes' : 'no',
            'e' => '',
            default => self::number($value),
        };
    }

    /** A number as people write it: 4850000, not 4.85E6 or 4850000.0000001. */
    private static function number(string $value): string
    {
        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }
        $number = (float) $value;
        if (is_finite($number) && abs($number) < 1e15 && $number == floor($number)) {
            return (string) (int) $number;
        }

        return rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');
    }

    /** The cell's column from its address ("C7" is 2); `$next` when the file gives none. */
    private static function column(string $address, int $next): int
    {
        if (preg_match('/^([A-Z]{1,3})\d+$/', $address, $letters) !== 1) {
            return $next;
        }
        $column = 0;
        foreach (str_split($letters[1]) as $letter) {
            $column = $column * 26 + (ord($letter) - 64);
        }

        return $column - 1;
    }
}
