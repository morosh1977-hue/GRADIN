<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Exige un client connecté (Bearer token). */
class AuthenticateClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return response()->json(['error' => 'Connectez-vous pour continuer.'], 401);
        }

        $user = User::query()->where('api_token', hash('sha256', $token))->first();
        if (! $user) {
            return response()->json(['error' => 'Session expirée. Reconnectez-vous.'], 401);
        }

        $request->setUserResolver(fn () => $user);
        auth()->setUser($user);

        return $next($request);
    }
}
