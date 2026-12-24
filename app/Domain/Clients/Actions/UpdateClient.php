<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Ownership;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits a client.
 *
 * The same three rules as on the way in, for the same reason — a mobile
 * is digits, a duplicate is refused by name as well as by number, and a
 * salesperson cannot hand their client to a colleague (see Ownership).
 *
 * Whether this person may edit *this* client at all is not asked here: it
 * is row 5 of §4 applied to one row, which is ClientPolicy's answer, and
 * the screens ask it before they get this far.
 */
class UpdateClient
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ClientException
     */
    public function handle(Client $client, array $attributes): Client
    {
        $attributes = Arr::only($attributes, CreateClient::FIELDS);

        if (array_key_exists('phone', $attributes)) {
            $attributes['phone'] = Client::normalisePhone($attributes['phone']);
        }

        if (array_key_exists('sales_user_id', $attributes)) {
            $attributes['sales_user_id'] = Ownership::resolve($attributes['sales_user_id']);
        }

        $client->fill($attributes);

        $existing = Client::duplicates(
            (string) $client->name,
            $client->company,
            $client->phone,
            $client->getKey(),
        )->first();

        if ($existing !== null) {
            throw ClientException::duplicate($existing);
        }

        $changes = $this->log->pendingChanges($client);

        $client->save();

        if ($changes !== []) {
            $this->log->record('updated', $client, $changes);
        }

        return $client;
    }
}
