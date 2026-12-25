<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/* Point d'entrée des services. Le schéma MySQL est préparé par le middleware, pas ici. */
class AppServiceProvider extends ServiceProvider
{
    /* Enregistrement des services. GRADIN n'en ajoute pas. */
    public function register(): void
    {
    }

    /* Démarrage. Rien à brancher : les routes et le middleware suffisent. */
    public function boot(): void
    {
    }
}
