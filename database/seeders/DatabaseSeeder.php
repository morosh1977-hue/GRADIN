<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/*
 * Point d'entrée de php artisan db:seed.
 * Prépare matchs/prix et l'admin de démo (via GradinSchema).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(GradinSeeder::class);
    }
}
