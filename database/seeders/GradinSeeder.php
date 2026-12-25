<?php

namespace Database\Seeders;

use App\Services\GradinSchema;
use Illuminate\Database\Seeder;

/* Données de départ de GRADIN : matchs et prix, sans effacer ce qui existe. */
class GradinSeeder extends Seeder
{
    public function run(): void
    {
        GradinSchema::ensure();
    }
}
