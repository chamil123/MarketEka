<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The category tree, forms and places change rarely and are read on every page, so they are cached
 * until the catalogue changes (10 §6). Every change (import, and later each back-office save) calls
 * bump(), which moves all keys to a new version; old entries simply expire.
 *
 * Values hold catalogue objects (models, forms). The cache store restores only the classes listed
 * in config/cache.php `serializable_classes` (against object injection through a poisoned cache):
 * add a class there before caching it here.
 */
final class CatalogueCache
{
    private const string VERSION_KEY = 'catalogue:version';

    /**
     * The shape of the cached objects. Raise it whenever a cached class gains or loses a property
     * (FieldDefinition::$visionPrompt, FieldOption::$implies: 2), so a release never reads back an
     * object the previous code wrote: its new readonly properties would be uninitialised.
     */
    private const int FORMAT = 2;

    /** The version as last read, and when (real seconds): reads within a second ask no store. */
    private static ?int $version = null;

    private static float $versionReadAt = 0.0;

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function remember(string $key, Closure $build): mixed
    {
        return Cache::remember('catalogue:f'.self::FORMAT.':v'.self::version().':'.$key, now()->addDay(), $build);
    }

    /**
     * The catalogue's version: it changes whenever staff change the catalogue. Read from the store
     * at most once a second, so it can be asked on every lookup; a change made in this process is
     * seen at once, one made elsewhere within a second.
     */
    public static function version(): int
    {
        if (self::$version === null || microtime(true) - self::$versionReadAt >= 1.0) {
            self::$version = (int) Cache::get(self::VERSION_KEY, 1);
            self::$versionReadAt = microtime(true);
        }

        return self::$version;
    }

    public static function bump(): void
    {
        $next = (int) Cache::get(self::VERSION_KEY, 1) + 1;
        Cache::forever(self::VERSION_KEY, $next);
        self::$version = $next;
        self::$versionReadAt = microtime(true);
    }

    /** Forgets the version read, for a new cache store (tests). */
    public static function forgetVersion(): void
    {
        self::$version = null;
    }
}
