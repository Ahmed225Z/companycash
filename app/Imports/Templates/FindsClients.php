<?php

namespace App\Imports\Templates;

use App\Domain\Clients\Actions\CreateClient;
use App\Domain\Clients\Models\Client;

/**
 * The client a row names, made where there is none (§11).
 *
 * Found by the same reading CreateClient refuses a duplicate with, so
 * "Client A " and "client a" are one client and not three.
 */
trait FindsClients
{
    /**
     * @param  array<string, mixed>  $more  what a new one starts with
     */
    protected function client(string $name, array $more = []): Client
    {
        $client = Client::duplicates($name, null, null)->orderBy('id')->first();

        if ($client !== null) {
            return $client;
        }

        $client = app(CreateClient::class)->handle($more + ['name' => $name]);

        $this->newClients[] = $client->name;

        return $client;
    }
}
