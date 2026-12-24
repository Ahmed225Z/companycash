<?php

namespace App\Domain\Clients\Exceptions;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use RuntimeException;

/**
 * A refusal the person on the screen is meant to read.
 *
 * Three of them. The first is §5's own instruction — a client already on
 * the list is not added a second time — and it names the row that is
 * already there, because "already exists" with no name is a dead end:
 * the next thing anybody does is search for it.
 *
 * The second protects the channel report in §10 the way the accounts are
 * protected: a source with clients behind it is switched off rather than
 * deleted, or every cost-per-client computed over it loses its
 * denominator.
 *
 * The third is the same protection one step further in, and it arrived
 * with the ledger it protects (P12.9): a client with collections behind
 * them is *stopped* and not deleted. §10's client report reads years back
 * and §4 gives nobody a delete that would take a year of income with it.
 *
 * The message is written for the reader, like AccessException's (D-023).
 */
class ClientException extends RuntimeException
{
    public static function duplicate(Client $existing): self
    {
        return new self(__('clients.errors.duplicate', [
            'name' => $existing->company
                ? $existing->name.' — '.$existing->company
                : $existing->name,
        ]));
    }

    public static function inUse(Client $client, int $entries): self
    {
        return new self(__('clients.errors.in_use', [
            'name' => $client->name,
            'count' => $entries,
        ]));
    }

    public static function sourceInUse(ClientSource $source, int $clients): self
    {
        return new self(__('clients.sources.errors.in_use', [
            'name' => $source->name,
            'count' => $clients,
        ]));
    }
}
