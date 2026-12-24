<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Models\ClientSource;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits a channel: its two names, and whether it is still offered.
 *
 * Switching one off is part of the form rather than an action of its own,
 * and the difference from the accounts is the reason: an account that is
 * off has to leave a default behind it and cannot be the last one
 * standing, while a channel nobody uses any more is simply a channel
 * nobody uses any more.
 */
class UpdateClientSource
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(ClientSource $source, array $attributes): ClientSource
    {
        $source->fill(Arr::only($attributes, CreateClientSource::FIELDS));

        $changes = $this->log->pendingChanges($source);

        $source->save();

        if ($changes !== []) {
            $this->log->record('updated', $source, $changes);
        }

        return $source;
    }
}
