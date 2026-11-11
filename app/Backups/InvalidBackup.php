<?php

namespace App\Backups;

use RuntimeException;

/**
 * A file that cannot be restored from.
 *
 * Three ways that happens, and all three are decided before a single row
 * is written: the file is not JSON, it is JSON written to a version of the
 * format this code does not read, or it points at a category that is not
 * in it. The last one matters most — an expense whose category is missing
 * would otherwise be a foreign key error halfway through a restore, which
 * is a true answer nobody can act on.
 */
class InvalidBackup extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self(__('exports.backup.errors.unreadable'));
    }

    public static function unsupportedFormat(mixed $format): self
    {
        return new self(__('exports.backup.errors.format', [
            'found' => is_scalar($format) ? (string) $format : '—',
            'expected' => (string) Backup::FORMAT,
        ]));
    }

    public static function missingCategory(int $id): self
    {
        return new self(__('exports.backup.errors.missing_category', ['id' => (string) $id]));
    }
}
