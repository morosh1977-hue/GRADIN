<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\Gradin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/* Connexion et profil administrateur. */
class AdminAuthController extends Controller
{
    /* POST /api/admin/login — connexion admin. */
    public function login(Request $request): JsonResponse
    {
        $payload = Gradin::body($request);
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        $admin = Admin::query()->where('email', $email)->first();
        if (! $admin || ! Hash::check($password, $admin->password)) {
            return response()->json(['error' => 'Identifiants admin incorrects.'], 401);
        }

        $token = $admin->issueToken();

        return response()->json([
            'token' => $token,
            'user' => $admin->toFrontend(),
        ]);
    }

    /* POST /api/admin/logout — invalide le jeton admin. */
    public function logout(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();
        $admin->forceFill(['api_token' => null])->save();

        return response()->json(['ok' => true]);
    }

    /* GET /api/admin/me — profil admin connecté. */
    public function me(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        return response()->json(['user' => $admin->toFrontend()]);
    }
}
