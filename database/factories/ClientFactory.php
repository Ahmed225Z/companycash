<?php

namespace Database\Factories;

use App\Domain\Clients\Enums\ClientStatus;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /**
     * A client with a name, a company and a mobile nobody else has.
     *
     * The phone is digits, which is what the column holds once
     * CreateClient has normalised it — a factory that wrote "+20 100 ..."
     * would be writing a row the application never writes.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->unique()->company(),
            'phone' => '01'.fake()->unique()->numerify('#########'),
            'email' => fake()->unique()->safeEmail(),
            'country' => 'مصر',
            'default_currency' => 'EGP',
            'sales_user_id' => null,
            'source_id' => null,
            'first_deal_at' => null,
            'status' => ClientStatus::Active->value,
        ];
    }

    /**
     * The salesperson this client belongs to.
     */
    public function of(User|int $user): static
    {
        return $this->state(fn (array $attributes) => [
            'sales_user_id' => $user instanceof User ? $user->getKey() : $user,
        ]);
    }

    public function from(ClientSource|int $source): static
    {
        return $this->state(fn (array $attributes) => [
            'source_id' => $source instanceof ClientSource ? $source->getKey() : $source,
        ]);
    }

    public function stopped(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ClientStatus::Stopped->value,
        ]);
    }
}
