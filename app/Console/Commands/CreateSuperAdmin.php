<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;

class CreateSuperAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name=Administrateur}';
    protected $description = 'Creates a super administrator (2FA is set up at first sign-in)';

    public function handle(): int
    {
        $password = $this->secret('Password (at least 10 characters)');
        if (strlen((string) $password) < 10) {
            $this->error('Password too short.');

            return self::FAILURE;
        }
        Admin::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->option('name'), 'password' => $password, 'role' => 'super_admin', 'status' => 'active',
        ]);
        $this->info('Super administrator created.');

        return self::SUCCESS;
    }
}
