<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Gradin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/* Inscription, connexion et profil du client. */
class ClientAuthController extends Controller
{
    /* POST /api/auth/register — e-mail unique, mot de passe ≥ 8 caractères. */
    public function register(Request $request): JsonResponse
    {
        $payload = Gradin::body($request);
        $name = trim((string) ($payload['name'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            return response()->json(['error' => 'Nom, e-mail et mot de passe sont requis.'], 400);
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['error' => 'Adresse e-mail invalide.'], 400);
        }
        if (strlen($password) < 8) {
            return response()->json(['error' => 'Le mot de passe doit contenir au moins 8 caractères.'], 400);
        }
        if (User::query()->where('email', $email)->exists()) {
            return response()->json(['error' => 'Cet e-mail est déjà utilisé.'], 409);
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
        $token = $user->issueToken();

        return response()->json([
            'token' => $token,
            'user' => $user->toFrontend(),
        ], 201);
    }

    /* POST /api/auth/login — connexion client. */
    public function login(Request $request): JsonResponse
    {
        $payload = Gradin::body($request);
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->password)) {
            return response()->json(['error' => 'E-mail ou mot de passe incorrect.'], 401);
        }

        $token = $user->issueToken();

        return response()->json([
            'token' => $token,
            'user' => $user->toFrontend(),
        ]);
    }

    /* POST /api/auth/logout — invalide le jeton courant. */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['api_token' => null])->save();

        return response()->json(['ok' => true]);
    }

    /* GET /api/auth/me — profil du client connecté. */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['user' => $user->toFrontend()]);
    }
}
