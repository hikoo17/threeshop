<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MarketplaceSeeder::class,
            CategorySeeder::class,
            UnitSeeder::class,
        ]);

        // Akun demo HANYA untuk environment non-production.
        // Kredensial login: demo@tutax.test / password
        if (! app()->environment('production')) {
            User::query()->firstOrCreate(
                ['email' => 'demo@tutax.test'],
                [
                    'name' => 'Demo Tutax',
                    'password' => 'password',
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
