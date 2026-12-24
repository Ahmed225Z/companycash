<?php

namespace App\Backups;

use RuntimeException;

/**
 * A file that cannot be restored from.
 *
 * Five ways that happens, and all five are decided before a single row is
 * written: the file is not JSON, it is JSON written to a version of the
 * format this code does not read, it points at a category or at some
 * other row that is not in it, or it was written before the income module
 * and is being restored onto a database that has one.
 *
 * The missing rows matter most — an expense whose category is missing, or
 * a collection whose client is, would otherwise be a foreign key error
 * halfway through a restore, which is a true answer nobody can act on.
 *
 * The last is the one that is about this installation rather than about
 * the file: such a file carries the accounts and says nothing about the
 * collections that stand on them, so replacing the one would leave the
 * other pointing at nothing (Restore::checkItStands).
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

    public static function missingRow(string $table, int $id): self
    {
        return new self(__('exports.backup.errors.missing_row', [
            'table' => $table,
            'id' => (string) $id,
        ]));
    }

    public static function missingLedger(): self
    {
        return new self(__('exports.backup.errors.missing_ledger'));
    }
}
