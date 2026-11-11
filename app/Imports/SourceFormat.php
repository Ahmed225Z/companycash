<?php

namespace App\Imports;

use App\Imports\Readers\CsvReader;
use App\Imports\Readers\JsonReader;
use App\Imports\Readers\XlsxReader;

/**
 * The three shapes a file may arrive in.
 *
 * Two of them are the two this system writes (D-050), so the file a
 * reader exported on Sunday is a file they can hand back on Monday. The
 * third is JSON, and it is the odd one: a JSON file may be rows like the
 * other two, or it may be a whole backup — and which of the two it is
 * is read off the file itself rather than asked (D-060).
 *
 * The extension decides which reader, not the browser's content type: a
 * CSV arrives as `text/plain`, as `application/vnd.ms-excel` or as
 * nothing at all depending on which machine uploaded it, and the one
 * thing every one of them agrees on is the name.
 */
enum SourceFormat: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';
    case Json = 'json';

    /**
     * Every extension the upload accepts, including the ones that are
     * another spelling of one of these.
     *
     * @var array<string, string>
     */
    public const EXTENSIONS = [
        'xlsx' => 'xlsx',
        'xls' => 'xlsx',
        'csv' => 'csv',
        'txt' => 'csv',
        'tsv' => 'csv',
        'json' => 'json',
    ];

    public static function ofFile(string $fileName): ?self
    {
        $extension = mb_strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        return self::tryFrom(self::EXTENSIONS[$extension] ?? '');
    }

    public function reader(): Reader
    {
        return match ($this) {
            self::Xlsx => app(XlsxReader::class),
            self::Csv => app(CsvReader::class),
            self::Json => app(JsonReader::class),
        };
    }

    public function label(): string
    {
        return __('imports.formats.'.$this->value);
    }
}
