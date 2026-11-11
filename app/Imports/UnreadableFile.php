<?php

namespace App\Imports;

use RuntimeException;

/**
 * A file the importer cannot get as far as reading rows out of.
 *
 * Kept apart from a row that is wrong, and the difference is what the
 * reader can do about it. A bad row is in the preview with its number and
 * its reason, and the rest of the file still imports. A file that is not
 * a spreadsheet at all, or is one with nothing in it, has no rows to
 * preview — so it is refused at the upload, before a mapping screen that
 * would have nothing to map.
 */
class UnreadableFile extends RuntimeException
{
    public static function unknownFormat(string $fileName): self
    {
        return new self(__('imports.errors.format', ['file' => $fileName]));
    }

    public static function unreadable(): self
    {
        return new self(__('imports.errors.unreadable'));
    }

    public static function empty(): self
    {
        return new self(__('imports.errors.empty'));
    }
}
