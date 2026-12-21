<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Gives an existing user the admin role (F3). No admin password lives in the repo or in .env.
 */
class MakeAdminCommand extends Command
{
    protected $signature = 'make:admin {email : E-mail of an existing user}';

    protected $description = 'Give an existing user the admin role';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with this e-mail.');

            return self::FAILURE;
        }

        $user->is_admin = true;
        $user->save();

        $this->info("{$user->name} is now an admin.");

        return self::SUCCESS;
    }
}
