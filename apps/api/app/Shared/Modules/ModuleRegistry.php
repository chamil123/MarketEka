<?php

declare(strict_types=1);

namespace App\Shared\Modules;

/**
 * Reads config/modules.php: the list of modules, what each may depend on, and the tables it owns.
 */
final class ModuleRegistry
{
    public const string NAMESPACE = 'App\\Modules\\';

    /**
     * Namespaces inside a module that other modules may reference.
     *
     * @var list<string>
     */
    public const array PUBLIC_NAMESPACES = ['Contracts', 'Events'];

    /**
     * @return array<string, array{purpose: string, depends_on: list<string>, tables: list<string>}>
     */
    public static function all(): array
    {
        /** @var array<string, array{purpose: string, depends_on: list<string>, tables: list<string>}> $modules */
        $modules = config('modules', []);

        return $modules;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return class-string<ModuleServiceProvider>
     */
    public static function providerFor(string $module): string
    {
        /** @var class-string<ModuleServiceProvider> $class */
        $class = self::NAMESPACE.$module.'\\'.$module.'ServiceProvider';

        return $class;
    }

    /**
     * The module a fully qualified class name belongs to, or null if it is outside the modules.
     */
    public static function moduleOf(string $class): ?string
    {
        $class = ltrim($class, '\\');

        if (! str_starts_with($class, self::NAMESPACE)) {
            return null;
        }

        $rest = substr($class, strlen(self::NAMESPACE));
        $module = strstr($rest, '\\', true);

        return $module === false ? $rest : $module;
    }

    /**
     * Whether a class is part of its module's public surface (Contracts\ or Events\).
     */
    public static function isPublic(string $class): bool
    {
        $module = self::moduleOf($class);

        if ($module === null) {
            return false;
        }

        $rest = substr(ltrim($class, '\\'), strlen(self::NAMESPACE.$module.'\\'));

        foreach (self::PUBLIC_NAMESPACES as $public) {
            if (str_starts_with($rest, $public.'\\')) {
                return true;
            }
        }

        return false;
    }
}
