<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Enums\ClientStatus;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Ownership;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Adds a client.
 *
 * Three things happen here that no form should be trusted to do, because
 * the importer in P13 and the API after it will not fill in a form:
 *
 * The mobile is normalised to digits, so the unique index on it is a real
 * guard rather than a guard against one particular spelling.
 *
 * The duplicate is refused by name as well as by number (§5), which the
 * index cannot do — see Client::duplicates().
 *
 * And the salesperson is settled by Ownership rather than taken from the
 * request: a client added by somebody who may only manage their own is
 * theirs the moment it exists, or they would lose it on save.
 */
class CreateClient
{
    public const FIELDS = [
        'name', 'company', 'phone', 'email', 'country',
        'default_currency', 'sales_user_id', 'source_id',
        'first_deal_at', 'status',
    ];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ClientException
     */
    public function handle(array $attributes): Client
    {
        $attributes = Arr::only($attributes, self::FIELDS);
        $attributes['phone'] = Client::normalisePhone($attributes['phone'] ?? null);
        $attributes['status'] = $attributes['status'] ?? ClientStatus::Active->value;
        $attributes['sales_user_id'] = Ownership::resolve($attributes['sales_user_id'] ?? null);

        $existing = Client::duplicates(
            (string) ($attributes['name'] ?? ''),
            $attributes['company'] ?? null,
            $attributes['phone'],
        )->first();

        if ($existing !== null) {
            throw ClientException::duplicate($existing);
        }

        $client = new Client($attributes);
        $client->save();

        $this->log->record('created', $client, $this->log->arriving($client));

        return $client;
    }
}
