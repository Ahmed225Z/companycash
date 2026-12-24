<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\ClientSource;
use App\Support\ActivityLogger;

/**
 * Removes a channel nobody came from.
 *
 * The refusal is the same shape as an account's and for the same reason:
 * a channel with clients behind it is the denominator of a cost per
 * client in section 10, and deleting it would null the column on every
 * one of those clients — quietly, because the foreign key is written to
 * null rather than to refuse. "Facebook brought in 31 clients, switch it
 * off instead" is the sentence the manager needs.
 */
class DeleteClientSource
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws ClientException
     */
    public function handle(ClientSource $source): void
    {
        $clients = $source->clients()->count();

        if ($clients > 0) {
            throw ClientException::sourceInUse($source, $clients);
        }

        $departing = $this->log->departing($source);

        $source->delete();

        $this->log->record('deleted', $source, $departing);
    }
}
