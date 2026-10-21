<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Lucide icons, inlined from the copies in resources/svg/lucide.
 *
 * Only what is inside the <svg> element is kept — the x-ui.icon component
 * draws the element itself, so size, stroke and colour stay the caller's
 * decision rather than being frozen into every file.
 */
class Icon
{
    public const DIRECTORY = 'svg/lucide';

    /**
     * Resolved bodies for this request.
     *
     * @var array<string, string>
     */
    protected static array $bodies = [];

    public static function body(string $name): string
    {
        return static::$bodies[$name] ??= static::read($name);
    }

    public static function exists(string $name): bool
    {
        return static::valid($name) && is_file(static::path($name));
    }

    /**
     * Every icon available to the interface, in alphabetical order.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        $files = glob(resource_path(self::DIRECTORY).'/*.svg') ?: [];

        return array_values(array_map(
            fn (string $file) => basename($file, '.svg'),
            $files,
        ));
    }

    protected static function read(string $name): string
    {
        if (! static::valid($name)) {
            throw new InvalidArgumentException("[{$name}] is not a valid icon name.");
        }

        $path = static::path($name);

        if (! is_file($path)) {
            throw new InvalidArgumentException(
                "Icon [{$name}] is not in resources/".self::DIRECTORY.'. Copy it from lucide-static first.'
            );
        }

        preg_match('/<svg[^>]*>(?<body>.*)<\/svg>/s', (string) file_get_contents($path), $matches);

        return trim($matches['body'] ?? '');
    }

    protected static function valid(string $name): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name);
    }

    protected static function path(string $name): string
    {
        return resource_path(self::DIRECTORY."/{$name}.svg");
    }
}
