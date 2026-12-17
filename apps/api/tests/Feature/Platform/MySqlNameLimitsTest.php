<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/**
 * Production runs MySQL, which refuses a table or index name longer than 64 characters; the tests
 * run on SQLite, which does not. A generated index name (table + columns + kind) passes the
 * tests and then stops the first migration on the server (found 12 Dec 2026: two did). Every
 * name is checked here, on the migrated test database.
 */
it('keeps every table and index name within MySQL\'s 64 characters', function (): void {
    $tooLong = [];
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        if (strlen($table) > 64) {
            $tooLong[] = "table {$table}";
        }
        foreach (Schema::getIndexes($table) as $index) {
            if (strlen((string) $index['name']) > 64) {
                $tooLong[] = "{$table}: {$index['name']} (".strlen((string) $index['name']).')';
            }
        }
    }

    expect($tooLong)->toBe([]);
});
