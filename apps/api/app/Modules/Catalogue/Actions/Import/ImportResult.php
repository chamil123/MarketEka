<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

/**
 * What one import did to one table.
 */
final class ImportResult
{
    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    public int $retired = 0;

    public function __construct(public readonly string $table) {}

    public function count(bool $wasCreated, bool $wasChanged): void
    {
        if ($wasCreated) {
            $this->created++;
        } elseif ($wasChanged) {
            $this->updated++;
        } else {
            $this->unchanged++;
        }
    }

    /**
     * @return array{table: string, created: int, updated: int, unchanged: int, retired: int}
     */
    public function toArray(): array
    {
        return [
            'table' => $this->table,
            'created' => $this->created,
            'updated' => $this->updated,
            'unchanged' => $this->unchanged,
            'retired' => $this->retired,
        ];
    }
}
