<?php

declare(strict_types=1);

use App\Shared\Media\MemoryLimit;

/*
 * The memory for decoding photos is raised to at least what a photo needs, never lowered: a test
 * run or a worker given more keeps it, and one without a limit stays so.
 */

it('raises the memory limit, never lowers it, and leaves no limit alone', function (): void {
    $before = (string) ini_get('memory_limit');

    try {
        ini_set('memory_limit', '1G');
        MemoryLimit::atLeast('2G');
        expect(ini_get('memory_limit'))->toBe('2G');

        MemoryLimit::atLeast('512M');
        MemoryLimit::atLeast('');
        expect(ini_get('memory_limit'))->toBe('2G');

        ini_set('memory_limit', '-1');
        MemoryLimit::atLeast('512M');
        expect(ini_get('memory_limit'))->toBe('-1');
    } finally {
        ini_set('memory_limit', $before);
    }
});
