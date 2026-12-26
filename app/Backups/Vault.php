<?php

namespace App\Backups;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The daily backups, on the private disk (§13).
 *
 * The disk is the record, as it is for the exports: a file being there is
 * what "the backup was taken" means, so no row anywhere can claim one
 * that is missing.
 */
final class Vault
{
    /** The files this class wrote, and the only ones it will ever remove. */
    private const PATTERN = '/^companycash-backup-\d{8}-\d{6}\.json$/';

    public function __construct(private readonly Backup $backup) {}

    /**
     * Take one now, and let the oldest go.
     *
     * Written to a local file first and moved into place whole, so a run
     * that dies halfway leaves no file that looks like a backup.
     */
    public function take(): string
    {
        $name = $this->backup->fileName();
        $partial = tempnam(sys_get_temp_dir(), 'backup');
        $handle = fopen($partial, 'wb');

        try {
            $this->backup->writeTo(function (string $chunk) use ($handle): void {
                if (fwrite($handle, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('The backup could not be written in full.');
                }
            });

            fclose($handle);
            $handle = fopen($partial, 'rb');

            if (! $this->disk()->put($this->path($name), $handle)) {
                throw new RuntimeException('The backup could not be stored.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            @unlink($partial);
        }

        $this->prune();

        return $name;
    }

    /**
     * What is kept, newest first.
     *
     * @return list<array{name: string, size: int, at: Carbon}>
     */
    public function files(): array
    {
        return collect($this->disk()->files((string) config('backups.directory')))
            ->map(fn (string $path) => basename($path))
            ->filter(fn (string $name) => preg_match(self::PATTERN, $name) === 1)
            ->sortDesc()
            ->map(fn (string $name) => [
                'name' => $name,
                'size' => $this->disk()->size($this->path($name)),
                'at' => Carbon::createFromFormat('Ymd-His', substr($name, 19, 15)),
            ])
            ->values()
            ->all();
    }

    public function has(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1 && $this->disk()->exists($this->path($name));
    }

    public function path(string $name): string
    {
        return config('backups.directory').'/'.$name;
    }

    public function disk(): FilesystemAdapter
    {
        return Storage::disk((string) config('backups.disk'));
    }

    private function prune(): void
    {
        $keep = (int) config('backups.keep');

        if ($keep < 1) {
            return;
        }

        foreach (array_slice($this->files(), $keep) as $file) {
            $this->disk()->delete($this->path($file['name']));
        }
    }
}
