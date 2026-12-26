<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Support\ActivityLogger;
use App\Support\References;

/**
 * Removes a client.
 *
 * A hard delete and no trash, the same reading as an account's: what this
 * removes is a row somebody typed by mistake. A client the company has
 * actually worked with is *stopped* rather than deleted (ClientStatus) —
 * the income already collected from them is history, and §10 reads years
 * back.
 *
 * A client with collections behind them is refused, which is the note
 * P12.6 left here and P12.9 could finally write: there was nothing in the
 * database pointing at a client until the ledger existed, and a check
 * against a table that does not exist is a guess rather than a guard. The
 * refusal protects the ledger and not the row — §10's client report reads
 * years back, and the row those years are grouped along cannot be the row
 * that disappears.
 *
 * Who may delete at all is the matrix's answer and not this action's: §4
 * gives the salesperson "add a client and edit their own" and no delete,
 * which ClientPolicy says and the screen asks.
 */
class DeleteClient
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws ClientException
     */
    public function handle(Client $client): void
    {
        $entries = References::count('client_id', $client->getKey(), ['income_entries', 'receivables', 'recurring_templates']);

        if ($entries > 0) {
            throw ClientException::inUse($client, $entries);
        }

        // Read before the row goes, so the trail keeps what it said.
        $departing = $this->log->departing($client);

        $client->delete();

        $this->log->record('deleted', $client, $departing);
    }
}
