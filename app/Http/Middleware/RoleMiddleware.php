<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Contrôle de rôle GRADIN via Bearer token.
 * Usage route : middleware RoleMiddleware::class.':admin'
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return response()->json(['error' => 'Non authentifié.'], 401);
        }

        $hash = hash('sha256', $token);
        $role = null;
        $actor = null;

        if (in_array('admin', $roles, true) || $roles === []) {
            $admin = Admin::query()->where('api_token', $hash)->first();
            if ($admin) {
                $role = 'admin';
                $actor = $admin;
            }
        }

        if ($role === null && (in_array('client', $roles, true) || $roles === [])) {
            $user = User::query()->where('api_token', $hash)->first();
            if ($user) {
                $role = 'client';
                $actor = $user;
            }
        }

        if ($role === null || $actor === null) {
            return response()->json(['error' => 'Accès refusé : permissions insuffisantes.'], 403);
        }

        if ($roles !== [] && ! in_array($role, $roles, true)) {
            return response()->json(['error' => 'Accès refusé : permissions insuffisantes.'], 403);
        }

        $request->setUserResolver(fn () => $actor);
        if ($role === 'admin') {
            auth()->guard('admin')->setUser($actor);
        } else {
            auth()->setUser($actor);
        }

        return $next($request);
    }
}
