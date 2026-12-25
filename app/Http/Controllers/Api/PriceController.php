<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Gradin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/* GET et PUT /api/prices. Cinq tarifs par sport, en dirhams. */
class PriceController extends Controller
{
    /* GET /api/prices — les cinq tarifs de chaque sport. */
    public function index(): JsonResponse
    {
        return response()->json($this->catalog());
    }

    /* PUT /api/prices — enregistre nord, est, sud, ouest et vip pour un sport. */
    public function update(Request $request): JsonResponse
    {
        $payload = Gradin::body($request);
        $sport = trim((string) ($payload['sport'] ?? ''));
        $prices = $payload['prices'] ?? null;
        if (! in_array($sport, Gradin::SPORTS, true) || ! is_array($prices)) {
            return response()->json(['error' => 'Prix incomplets.'], 400);
        }
        foreach (Gradin::STANDS as $standId) {
            if (! isset($prices[$standId]) || ! is_numeric($prices[$standId]) || (int) $prices[$standId] < 0) {
                return response()->json(['error' => 'Chaque tribune doit avoir un prix en DH.'], 400);
            }
            /* Met à jour le tarif, ou l'insère s'il n'existe pas encore. */
            DB::table('prices')->updateOrInsert(
                ['sport' => $sport, 'stand_id' => $standId],
                ['price' => (int) $prices[$standId]]
            );
        }

        return response()->json($this->catalog());
    }

    /* Catalogue groupé : sport, puis tribune. */
    private function catalog(): array
    {
        $catalog = [];
        foreach (DB::table('prices')->orderBy('sport')->orderBy('stand_id')->get() as $row) {
            $catalog[$row->sport][$row->stand_id] = (int) $row->price;
        }

        return $catalog;
    }
}
