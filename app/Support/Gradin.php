<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/* Règles partagées : corps JSON, validation d'un match, id unique, prix d'une place. */
class Gradin
{
    /* Sports acceptés par l'API. Tout autre valeur redevient football. */
    public const SPORTS = ['football', 'basket', 'tennis', 'ufc'];

    /* Tribunes plus la loge. L'honneur est stocké sous le nom est. */
    public const STANDS = ['nord', 'est', 'sud', 'ouest', 'vip'];

    /* Corps JSON. Tableau vide si la requête n'envoie rien. */
    public static function body(Request $request): array
    {
        $raw = $request->getContent();
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            throw new HttpResponseException(response()->json(['error' => 'JSON invalide.'], 400));
        }

        return $data;
    }

    /* Valide un match. Un sport inconnu redevient football. */
    public static function matchPayload(Request $request, ?string $existingId = null): array
    {
        $payload = self::body($request);
        $home = trim((string) ($payload['home'] ?? ''));
        $away = trim((string) ($payload['away'] ?? ''));
        $when = trim((string) ($payload['when'] ?? ''));
        $place = trim((string) ($payload['place'] ?? ''));
        $tag = trim((string) ($payload['tag'] ?? ''));
        $sport = trim((string) ($payload['sport'] ?? ''));
        if (! in_array($sport, self::SPORTS, true)) {
            $sport = 'football';
        }
        if ($tag === '') {
            $tag = ['basket' => 'Nationale 1', 'tennis' => 'Circuit', 'ufc' => 'Fight Night', 'football' => 'Botola'][$sport];
        }
        if ($home === '' || $away === '' || $when === '' || $place === '') {
            throw new HttpResponseException(response()->json([
                'error' => 'Remplissez les deux équipes, la date et le stade.',
            ], 400));
        }

        return [
            'id' => $existingId,
            'tag' => $tag,
            'home' => $home,
            'away' => $away,
            'when' => $when,
            'place' => $place,
            'sport' => $sport,
        ];
    }

    /* Id lisible, puis -2, -3… s'il existe déjà. */
    public static function uniqueId(string $home, string $away): string
    {
        $raw = strtolower($home.'-'.$away);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $raw), '-');
        if ($base === '') {
            $base = 'match';
        }
        $candidate = $base;
        $n = 2;
        while (DB::table('matches')->where('id', $candidate)->exists()) {
            $candidate = $base.'-'.$n;
            $n++;
        }

        return $candidate;
    }

    /* Prix figé à la vente. La loge lit la ligne vip. */
    public static function categoryPrice(string $sport, string $standId, bool $vip): int
    {
        $key = $vip ? 'vip' : $standId;
        $price = DB::table('prices')->where('sport', $sport)->where('stand_id', $key)->value('price');

        return $price === null ? 0 : (int) $price;
    }
}
