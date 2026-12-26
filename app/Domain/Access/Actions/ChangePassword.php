<?php

namespace App\Domain\Access\Actions;

use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Somebody changes their own password (§13).
 *
 * Every other session of theirs ends with the old password: whoever
 * changes it because somebody else may know it means that somebody to be
 * out. The one they are sitting at stays.
 */
class ChangePassword
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(User $user, string $password, ?string $session = null): void
    {
        DB::transaction(function () use ($user, $password, $session) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table'))
                    ->where('user_id', $user->getKey())
                    ->when($session !== null, fn ($query) => $query->where('id', '!=', $session))
                    ->delete();
            }

            // The fact, not the value (see ResetUserPassword).
            $this->log->record('updated', $user, ['password' => ['from' => null, 'to' => null]]);
        });
    }
}
