<?php

namespace App\Policies;

use App\Domain\Access\Enums\Ability;
use App\Domain\Clients\Models\Client;
use App\Models\User;

/**
 * Row 5 of the matrix applied to one client.
 *
 * The row reads: the manager and the office manager get the clients and the
 * services; the salesperson gets "add a client and edit their own". Three
 * of those four words need answering per row rather than per screen, and
 * this is where that happens.
 *
 * `create` is the widest of them: all three roles add a client, because
 * that is what the row says. Who the new client then belongs to is not a
 * permission question and is settled by App\Domain\Clients\Ownership.
 *
 * `delete` is the narrowest. The row gives the salesperson adding and
 * editing and says nothing about removing — and a client is deleted here
 * only while nothing points at it (DeleteClient), so the answer that
 * matches the sentence is the one that keeps the figures: whoever manages
 * every client may delete one, and whoever manages their own may not.
 */
class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Ability::ManageClients)
            || $user->allows(Ability::ManageOwnClients);
    }

    /**
     * Whether this particular client is one this person reads.
     *
     * The same question the screen's list asks with Client::ownedBy, so
     * the row somebody cannot see is the row they cannot open.
     */
    public function view(User $user, Client $client): bool
    {
        if ($user->allows(Ability::ManageClients)) {
            return true;
        }

        return $user->allows(Ability::ManageOwnClients)
            && $client->sales_user_id === $user->getKey();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Client $client): bool
    {
        return $this->view($user, $client);
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->allows(Ability::ManageClients);
    }
}
