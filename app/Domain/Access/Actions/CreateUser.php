<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\Enums\Role;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Creates an account.
 *
 * The only way one is made outside the seeder: self-registration has been
 * unavailable since P0.3, and the system has had a single administrator
 * ever since. The role is required rather than defaulted — an account
 * that arrives without one can do nothing at all, which is the right
 * failure but a poor thing to create on purpose.
 *
 * The password is hashed by the model's cast, and never written to the
 * trail: the log records that an account was created and what it may do,
 * which is what somebody reading the trail needs to know.
 */
class CreateUser
{
    public const FIELDS = ['name', 'email', 'role', 'password', 'is_active'];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): User
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        $user = new User;
        $user->fill($attributes);
        $user->role = $attributes['role'] instanceof Role
            ? $attributes['role']
            : Role::from((string) $attributes['role']);
        $user->is_active = (bool) ($attributes['is_active'] ?? true);
        $user->save();

        // The password is not among these: ActivityLogger::IGNORED
        // keeps every secret out of the trail, whichever action writes
        // the line.
        $this->log->record('created', $user, $this->log->arriving($user));

        return $user;
    }
}
