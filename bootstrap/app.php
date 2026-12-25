<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /* Prépare les tables GRADIN avant chaque appel /api. */
        $middleware->api(prepend: [
            \App\Http\Middleware\EnsureGradinSchema::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /* Même message qu'avant : une place déjà vendue répond 409. */
        $exceptions->render(function (QueryException $error, Request $request) {
            if ($request->is('api/*') && (string) $error->getCode() === '23000') {
                return response()->json(['error' => "Cette place vient d'être réservée."], 409);
            }
        });
    })->create();
