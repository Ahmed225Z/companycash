<?php

namespace App\Support;

use App\Reports\BrandMark;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Who the company is, as a name and as a mark.
 *
 * Two settings had no reader until the settings screen existed, and a
 * setting nobody reads is a field that does nothing (D-068). These are
 * them: `company_name` is what the system calls the company, and
 * `company_logo` is the square beside it — the sidebar's, and the one at
 * the top of the first page of a printed report.
 *
 * Both have an answer whether or not anything has been saved. The name
 * falls back to the one in the translations, and the mark falls back to
 * the drawn square the system has always carried (see BrandMark), so a
 * fresh installation looks finished rather than looking broken.
 *
 * The file itself is on the private disk, like a receipt, and is served
 * by a controller rather than from a public URL. That costs a route and
 * saves a `storage:link` on every machine this is ever installed on; the
 * printed report does not go through the route at all, because mPDF
 * cannot fetch one — it gets the bytes.
 */
final readonly class CompanyMark
{
    public const DISK = 'local';

    public const DIRECTORY = 'company';

    /** @var list<string> */
    public const MIMES = ['png', 'jpg', 'jpeg', 'webp', 'svg'];

    public const MAX_KILOBYTES = 1024;

    /**
     * What to call the company.
     */
    public static function name(): string
    {
        $stored = trim((string) Settings::get('company_name'));

        return $stored === '' ? __('common.company') : $stored;
    }

    /**
     * Where the uploaded logo is, if there is one.
     */
    public static function path(): ?string
    {
        $path = Settings::get('company_logo');

        if (! is_string($path) || $path === '') {
            return null;
        }

        // A path whose file is gone is no logo at all, the same way a
        // missing receipt is a 404 rather than a broken image.
        return self::disk()->exists($path) ? $path : null;
    }

    public static function hasLogo(): bool
    {
        return self::path() !== null;
    }

    /**
     * The logo as something a browser can ask for, or nothing when the
     * system is still wearing its own square.
     *
     * The timestamp is what makes a replacement show up: the address is
     * the same for every logo this company ever uploads, and without it a
     * browser would go on showing the one it already has.
     */
    public static function url(): ?string
    {
        $path = self::path();

        if ($path === null) {
            return null;
        }

        return route('settings.logo', ['v' => self::disk()->lastModified($path)]);
    }

    /**
     * The mark, ready to be put in an `<img src>` by something that
     * cannot fetch a URL.
     */
    public static function source(): string
    {
        $path = self::path();

        if ($path === null) {
            return BrandMark::source();
        }

        return 'data:'.self::mime($path).';base64,'.base64_encode(self::disk()->get($path));
    }

    /**
     * Keep this file as the logo, and let go of whatever was there.
     */
    public static function keep(string $path): void
    {
        $previous = self::path();

        Settings::set('company_logo', $path);

        if ($previous !== null && $previous !== $path) {
            self::disk()->delete($previous);
        }
    }

    /**
     * Back to the square the system draws itself.
     */
    public static function forget(): void
    {
        $path = self::path();

        Settings::forget('company_logo');

        if ($path !== null) {
            self::disk()->delete($path);
        }
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * What kind of picture this is, read off its name.
     *
     * The file was accepted against the same short list on the way in, so
     * there is nothing here that was not one of these.
     */
    public static function mime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };
    }
}
