<?php

use App\Support\Format;
use App\Support\Settings;

if (! function_exists('money')) {
    /**
     * An amount written for the language being read.
     *
     * The one piece of App\Support\Format that earns a global name: money
     * is printed on nearly every screen, and `{{ money($row->amount) }}`
     * is what keeps a view from reaching for number_format itself.
     */
    function money(int|float|string|null $amount, ?string $currency = null): string
    {
        return Format::money($amount, $currency);
    }
}

if (! function_exists('setting')) {
    /**
     * Read a system setting, falling back to its default.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}
