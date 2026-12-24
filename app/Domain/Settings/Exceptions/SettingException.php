<?php

namespace App\Domain\Settings\Exceptions;

use RuntimeException;

/**
 * A refusal about a setting, written for whoever is reading the screen.
 *
 * Three of them, and all three are about a value that could not be true
 * rather than a rule somebody invented.
 *
 * A key the system does not know is not a setting. The settings are a
 * list in App\Support\Settings, which is what the screen is drawn from
 * and what the defaults are read from (D-068) — a value stored under a
 * name nothing reads would be a figure nobody could find again.
 *
 * A setting with no date of effect is refused rather than dated quietly.
 * The name of the company is not a rate: giving it a timeline would
 * suggest the system could show last March's name, which it cannot and
 * should not.
 *
 * And a value that fails the setting's own rule is refused here and not
 * only on the form, because the form is not the only way in: the import
 * in P13 and the seeders write settings too.
 */
class SettingException extends RuntimeException
{
    /**
     * The form field this refusal belongs against, where there is one.
     */
    public string $field = 'value';

    public static function unknown(string $key): self
    {
        return self::about('key', __('settings.errors.unknown_key', ['key' => $key]));
    }

    public static function notDated(string $key): self
    {
        return self::about('key', __('settings.errors.not_dated', [
            'name' => __('settings.fields.'.$key),
        ]));
    }

    public static function invalid(string $key, string $message): self
    {
        return self::about('value', $message);
    }

    private static function about(string $field, string $message): self
    {
        $exception = new self($message);
        $exception->field = $field;

        return $exception;
    }
}
