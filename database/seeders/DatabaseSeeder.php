<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Données de démonstration (dev uniquement). Les numéros sont des numéros de test du sandbox MoMo. */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        $alice = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Ngono', 'phone' => '237670000001']);
        User::factory()->create(['first_name' => 'Paul', 'last_name' => 'Mbarga', 'phone' => '237670000002']);

        $alice->savingsAccounts()->create(['name' => 'Fonds d\'urgence', 'type' => 'libre', 'currency' => config('momo.currency'), 'balance' => 0]);
        $alice->savingsAccounts()->create(['name' => 'Rentrée scolaire', 'type' => 'bloquee', 'currency' => config('momo.currency'),
            'unlock_date' => now()->addMonths(8)->toDateString(), 'goal_amount' => 150000, 'balance' => 0]);
    }
}
