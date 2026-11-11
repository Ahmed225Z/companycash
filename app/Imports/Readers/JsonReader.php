<?php

namespace App\Imports\Readers;

use App\Backups\Backup;
use App\Imports\Reader;
use App\Imports\Table;
use App\Imports\UnreadableFile;
use App\Imports\Value;

/**
 * A JSON file, read as rows.
 *
 * Three shapes are accepted and they are the three that actually get
 * handed over: a plain array of objects, an object with the rows under
 * `expenses`, and an object with them under `rows` or `data` — which is
 * what most APIs wrap a list in. Anything else has no rows in it and is
 * refused at the upload.
 *
 * The headings are the keys, in the order they are first seen, and a
 * record that is missing a key reads as empty rather than as an error:
 * JSON leaves out what has no value where a spreadsheet writes an empty
 * cell, and the two mean the same thing.
 *
 * A **backup** is the one JSON file that does not come through here. It
 * is also an object with `expenses` in it, so it would read as rows and
 * import as a merge — which is not what restoring a backup means, and
 * would silently do the one thing the backup screen promises it will not
 * do (D-060). `isBackup` is how the file is asked before it is read, and
 * `Restore` is what answers it.
 */
class JsonReader implements Reader
{
    /** Where a list of records tends to be, in order of preference. */
    private const WRAPPERS = ['expenses', 'rows', 'data', 'items'];

    public function read(string $path): Table
    {
        $records = $this->records($this->document($path));

        if ($records === []) {
            throw UnreadableFile::empty();
        }

        return $this->table($records);
    }

    /**
     * Is this file a backup of the whole system rather than a list of
     * expenses?
     *
     * The format number is what decides, because it is the one thing a
     * backup promises its reader (see `Backup::FORMAT`). A file carrying
     * it was written by this system as a backup and nothing else; a file
     * without it is somebody's data whatever else is in it.
     */
    public function isBackup(string $path): bool
    {
        $document = @file_get_contents($path);

        if ($document === false) {
            return false;
        }

        $decoded = json_decode($document, true);

        return is_array($decoded) && array_key_exists('format', $decoded) && isset($decoded['categories']);
    }

    /**
     * The backup's own format number, for the message that refuses one
     * written by a newer version.
     */
    public function format(string $path): ?int
    {
        $decoded = json_decode((string) @file_get_contents($path), true);

        $format = is_array($decoded) ? ($decoded['format'] ?? null) : null;

        return is_numeric($format) ? (int) $format : null;
    }

    public function supportedFormat(string $path): bool
    {
        return $this->format($path) === Backup::FORMAT;
    }

    /**
     * @return array<string, mixed>|list<mixed>
     */
    private function document(string $path): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw UnreadableFile::unreadable();
        }

        $decoded = json_decode($contents, true);

        if (! is_array($decoded)) {
            throw UnreadableFile::unreadable();
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $document
     * @return list<array<string, mixed>>
     */
    private function records(array $document): array
    {
        if (array_is_list($document)) {
            return array_values(array_filter($document, 'is_array'));
        }

        foreach (self::WRAPPERS as $wrapper) {
            $rows = $document[$wrapper] ?? null;

            if (is_array($rows) && array_is_list($rows)) {
                return array_values(array_filter($rows, 'is_array'));
            }
        }

        throw UnreadableFile::unreadable();
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function table(array $records): Table
    {
        $headings = [];

        foreach ($records as $record) {
            foreach (array_keys($record) as $key) {
                $headings[(string) $key] = true;
            }
        }

        $headings = array_keys($headings);

        $rows = [];
        $numbers = [];

        foreach ($records as $index => $record) {
            $rows[] = array_map(
                fn (string $heading) => Value::text($record[$heading] ?? null) ?? '',
                $headings,
            );

            // A JSON array has no heading line, so its first record is
            // record one — which is what the reader will count to in a
            // text editor.
            $numbers[] = $index + 1;
        }

        return new Table($headings, $rows, $numbers);
    }
}
