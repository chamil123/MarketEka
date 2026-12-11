<?php

declare(strict_types=1);

namespace Tests\Support\Architecture;

use PhpToken;

/**
 * Lists the fully qualified names a PHP file refers to: its `use` imports (including group
 * imports and trait uses) and every qualified or fully qualified name in the code.
 * Unqualified names that are not imported belong to the file's own namespace, so they can
 * never cross a module boundary and are ignored. Strings are ignored.
 */
final class DependencyScanner
{
    /**
     * @return array{namespace: string, references: list<array{name: string, line: int}>}
     */
    public static function scan(string $code): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        $namespace = '';
        /** @var array<string, string> $aliases lower-case alias => fully qualified name */
        $aliases = [];
        $references = [];
        $depth = 0;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_NAME_QUALIFIED, T_STRING])) {
                $namespace = $tokens[$i + 1]->text;
                $aliases = [];
                $i++;

                continue;
            }

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;

                continue;
            }

            if ($token->text === '}') {
                $depth--;

                continue;
            }

            if ($token->is(T_USE)) {
                if (isset($tokens[$i + 1]) && $tokens[$i + 1]->text === '(') {
                    continue; // closure: function () use ($x)
                }

                if ($depth === 0) {
                    $i = self::readImport($tokens, $i + 1, $aliases, $references);

                    continue;
                }

                // trait use inside a class body: names resolved like any other name
                continue;
            }

            if ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $references[] = ['name' => ltrim($token->text, '\\'), 'line' => $token->line];
            } elseif ($token->is(T_NAME_QUALIFIED)) {
                $references[] = ['name' => self::resolve($token->text, $namespace, $aliases), 'line' => $token->line];
            } elseif ($token->is(T_NAME_RELATIVE)) {
                $references[] = ['name' => $namespace.'\\'.substr($token->text, strlen('namespace\\')), 'line' => $token->line];
            }
        }

        return ['namespace' => $namespace, 'references' => $references];
    }

    /**
     * Reads one top-level `use` statement starting at $i and returns the index of its ';'.
     *
     * @param  list<PhpToken>  $tokens
     * @param  array<string, string>  $aliases
     * @param  list<array{name: string, line: int}>  $references
     */
    private static function readImport(array $tokens, int $i, array &$aliases, array &$references): int
    {
        $count = count($tokens);
        $prefix = '';
        $current = null;
        $alias = null;
        $line = $tokens[$i]->line ?? 0;

        for (; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === ';') {
                self::addImport($prefix, $current, $alias, $line, $aliases, $references);

                return $i;
            }

            if ($token->is([T_FUNCTION, T_CONST])) {
                continue;
            }

            if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) && $current === null && $alias === null) {
                // "A\B\{" starts a group import
                if (isset($tokens[$i + 1], $tokens[$i + 2]) && $tokens[$i + 1]->is(T_NS_SEPARATOR) && $tokens[$i + 2]->text === '{') {
                    $prefix = $token->text;
                    $i += 2;

                    continue;
                }
                $current = $token->text;
                $line = $token->line;

                continue;
            }

            if ($token->is(T_AS) && isset($tokens[$i + 1])) {
                $alias = $tokens[$i + 1]->text;
                $i++;

                continue;
            }

            if ($token->text === ',') {
                self::addImport($prefix, $current, $alias, $line, $aliases, $references);
                $current = $alias = null;

                continue;
            }

            if ($token->text === '}') {
                self::addImport($prefix, $current, $alias, $line, $aliases, $references);
                $current = $alias = null;
                $prefix = '';
            }
        }

        return $i;
    }

    /**
     * Records one imported name (if any) as a reference and as an alias for later names.
     *
     * @param  array<string, string>  $aliases
     * @param  list<array{name: string, line: int}>  $references
     */
    private static function addImport(string $prefix, ?string $current, ?string $alias, int $line, array &$aliases, array &$references): void
    {
        if ($current === null) {
            return;
        }

        $name = ltrim($prefix === '' ? $current : $prefix.'\\'.$current, '\\');
        $separator = strrpos($name, '\\');
        $short = $alias ?? ($separator === false ? $name : substr($name, $separator + 1));
        $aliases[strtolower($short)] = $name;
        $references[] = ['name' => $name, 'line' => $line];
    }

    /**
     * @param  array<string, string>  $aliases
     */
    private static function resolve(string $name, string $namespace, array $aliases): string
    {
        $first = strstr($name, '\\', true);

        if ($first !== false && isset($aliases[strtolower($first)])) {
            return $aliases[strtolower($first)].substr($name, strlen($first));
        }

        return ltrim($namespace.'\\'.$name, '\\');
    }
}
