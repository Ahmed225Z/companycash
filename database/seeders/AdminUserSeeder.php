<?php

namespace Database\Seeders;

use App\Domain\Access\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the accounts a fresh installation starts with.
 *
 * Self-registration is disabled, so this seeder is the only way into a
 * fresh installation. The administrator is created everywhere; the other
 * two exist so that the three roles in §4 can actually be looked at
 * during development, and they are not created on a production
 * installation — a real one gets its accountant and its sales accounts
 * from the users screen, with a password the manager hands over.
 *
 * The credentials below are for local development — change the password
 * before the system is deployed anywhere real.
 */
class AdminUserSeeder extends Seeder
{
    public const EMAIL = 'admin@xtreme.local';

    public const PASSWORD = '!zW7pQq86YUYY@WzSSNL';

    public const ACCOUNTANT_EMAIL = 'accountant@xtreme.local';

    public const SALES_EMAIL = 'sales@xtreme.local';

    public function run(): void
    {
        $this->account(self::EMAIL, 'Xtreme Admin', Role::Manager);

        if (app()->isProduction()) {
            return;
        }

        $this->account(self::ACCOUNTANT_EMAIL, 'Xtreme Accountant', Role::Accountant);
        $this->account(self::SALES_EMAIL, 'Xtreme Sales', Role::Sales);
    }

    private function account(string $email, string $name, Role $role): void
    {
        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'role' => $role->value,
                'is_active' => true,
            ],
        );
    }
}
