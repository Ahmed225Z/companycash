<?php

namespace App\Domain\Access;

use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * What a password has to be, and how one is made.
 *
 * §13 asks for two things that are the same rule read from two sides: a
 * strong password, and a way for the manager to hand somebody a new one.
 * Both are here so there is one answer — the form that creates an account
 * checks against rules(), the reset generates with generate(), and a
 * generated password passes the rules by construction.
 *
 * `uncompromised()` is deliberately not among the rules: it asks a
 * service on the internet whether the password has been seen in a breach,
 * and a sign-in form that depends on a remote call is a sign-in form that
 * breaks when the line does.
 */
final class Passwords
{
    /** Long enough to be worth the arithmetic, short enough to be typed from a note. */
    public const LENGTH = 16;

    public const MINIMUM = 10;

    /**
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return [
            'string',
            Password::min(self::MINIMUM)->mixedCase()->numbers()->symbols(),
        ];
    }

    /**
     * A new password, strong by construction.
     *
     * Str::password mixes the four classes the rules ask for, so what
     * comes out of here is something the form above would accept.
     */
    public static function generate(): string
    {
        return Str::password(self::LENGTH);
    }
}
