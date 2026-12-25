<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SportMatch;
use App\Support\Gradin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/* Liste, crée, modifie et supprime les matchs. */
class MatchController extends Controller
{
    /* GET /api/matches — matchs dans l'ordre de création. */
    public function index(): JsonResponse
    {
        $matches = SportMatch::query()->orderBy('seq')->get()->map->toFrontend()->values();

        return response()->json($matches);
    }

    /* POST /api/matches — crée un match et lui donne un id unique. */
    public function store(Request $request): JsonResponse
    {
        $data = Gradin::matchPayload($request);
        /* L'id public vient des deux noms, pas du numéro seq. */
        $data['id'] = Gradin::uniqueId($data['home'], $data['away']);
        SportMatch::query()->create([
            'id' => $data['id'],
            'tag' => $data['tag'],
            'home' => $data['home'],
            'away' => $data['away'],
            'when_text' => $data['when'],
            'place' => $data['place'],
            'sport' => $data['sport'],
        ]);

        return response()->json($data, 201);
    }

    /* PUT /api/matches/{id} — met à jour le match sans changer son id. */
    public function update(Request $request, string $match): JsonResponse
    {
        /* Recherche par l'id public, pas par seq. */
        $row = SportMatch::query()->where('id', $match)->first();
        if (! $row) {
            return response()->json(['error' => 'Match introuvable.'], 404);
        }
        $data = Gradin::matchPayload($request, $match);
        $row->update([
            'tag' => $data['tag'],
            'home' => $data['home'],
            'away' => $data['away'],
            'when_text' => $data['when'],
            'place' => $data['place'],
            'sport' => $data['sport'],
        ]);

        return response()->json($data);
    }

    /* DELETE /api/matches/{id} — supprime le match et, par cascade, ses billets. */
    public function destroy(string $match): JsonResponse
    {
        $deleted = SportMatch::query()->where('id', $match)->delete();
        if ($deleted === 0) {
            return response()->json(['error' => 'Match introuvable.'], 404);
        }

        return response()->json(['ok' => true]);
    }
}
