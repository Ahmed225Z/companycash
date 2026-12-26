<?php

namespace App\Domain\Clients;

use App\Domain\Access\Enums\Ability;
use Illuminate\Support\Facades\Auth;

/**
 * Who a client belongs to, decided once.
 *
 * Row 5 of §4 gives the manager and the office manager every client and gives
 * the salesperson "add a client, and edit their own". The second half of
 * that sentence has a consequence nobody writes down: a salesperson may
 * not hand a client to a colleague. If they could, "their own" would be a
 * list they can add rows to and quietly take rows out of, and the
 * commission report in P14.2 would be reading a list somebody can edit
 * from both ends.
 *
 * So the rule is here rather than on the form: whoever may only manage
 * their own clients owns every client they write, whatever the request
 * said. A manager, an office manager and the importer in P13 name the
 * salesperson themselves — including naming nobody, which is a client
 * with no salesperson and not an error.
 */
class Ownership
{
    /**
     * The salesperson a client being written now is filed under.
     */
    public static function resolve(int|string|null $requested): ?int
    {
        $user = Auth::user();

        if ($user !== null
            && ! $user->allows(Ability::ManageClients)
            && $user->allows(Ability::ManageOwnClients)) {
            return $user->getKey();
        }

        return $requested === null || $requested === '' ? null : (int) $requested;
    }
}
