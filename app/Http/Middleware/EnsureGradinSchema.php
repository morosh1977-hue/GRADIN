<?php

namespace App\Http\Middleware;

use App\Services\GradinSchema;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Crée les tables manquantes et les données de départ, sans effacer l'existant. */
class EnsureGradinSchema
{
    /* Avant le contrôleur : tables et données de départ, sans toucher à l'existant. */
    public function handle(Request $request, Closure $next): Response
    {
        GradinSchema::ensure();

        return $next($request);
    }
}
