<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Exige un administrateur connecté (Bearer token). */
class AuthenticateAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return response()->json(['error' => 'Espace admin : connexion requise.'], 401);
        }

        $admin = Admin::query()->where('api_token', hash('sha256', $token))->first();
        if (! $admin) {
            return response()->json(['error' => 'Session admin expirée. Reconnectez-vous.'], 401);
        }

        $request->setUserResolver(fn () => $admin);
        auth()->guard('admin')->setUser($admin);

        return $next($request);
    }
}
