<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\TicketBooked;
use App\Models\Reservation;
use App\Models\SportMatch;
use App\Models\User;
use App\Support\Gradin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/* Billets : liste globale, liste d'un match, et vente d'une place. */
class ReservationController extends Controller
{
    /* GET /api/reservations — tous les billets (admin), du plus récent au plus ancien. */
    public function index(): JsonResponse
    {
        $rows = Reservation::query()->orderByDesc('id')->get()->map->toFrontend()->values();

        return response()->json($rows);
    }

    /* GET /api/my/reservations — billets du client connecté. */
    public function mine(Request $request): JsonResponse
    {
        $rows = Reservation::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->get()
            ->map->toFrontend()
            ->values();

        return response()->json($rows);
    }

    /* GET /api/matches/{id}/reservations — places déjà prises de ce match. */
    public function forMatch(string $match): JsonResponse
    {
        if (! SportMatch::query()->where('id', $match)->exists()) {
            return response()->json(['error' => 'Match introuvable.'], 404);
        }
        $rows = Reservation::query()->where('match_id', $match)->orderBy('id')->get()->map->toFrontend()->values();

        return response()->json($rows);
    }

    /* POST /api/matches/{id}/reservations — vend une place et fige son prix. */
    public function store(Request $request, string $match): JsonResponse
    {
        $payload = Gradin::body($request);
        $standId = trim((string) ($payload['standId'] ?? ''));
        $sector = trim((string) ($payload['sector'] ?? ''));
        $block = trim((string) ($payload['block'] ?? ''));
        $row = trim((string) ($payload['row'] ?? ''));
        $col = trim((string) ($payload['col'] ?? ''));
        $vip = ! empty($payload['vip']) ? 1 : 0;
        /* 1 devient 01, pour rester aligné avec les clés de sièges du navigateur. */
        if (ctype_digit($sector)) {
            $sector = str_pad($sector, 2, '0', STR_PAD_LEFT);
        }
        if ($standId === '' || $sector === '' || $block === '' || $row === '' || $col === '') {
            return response()->json(['error' => 'Place incomplète.'], 400);
        }

        $sport = SportMatch::query()->where('id', $match)->value('sport');
        if ($sport === null) {
            return response()->json(['error' => 'Match introuvable.'], 404);
        }

        /* Le prix est copié ici : un changement de tarif plus tard ne réécrit pas ce billet. */
        $saved = Reservation::query()->create([
            'match_id' => $match,
            'user_id' => $request->user()->id,
            'stand_id' => $standId,
            'sector' => $sector,
            'block' => $block,
            'row_no' => $row,
            'col_no' => $col,
            'vip' => $vip,
            'code' => 'GRD-'.random_int(1000, 9999),
            'created_at' => now('UTC')->format('Y-m-d\TH:i:sP'),
            'price' => Gradin::categoryPrice((string) $sport, $standId, $vip === 1),
        ]);

        /** @var User $user */
        $user = $request->user();
        $emailSent = $this->sendTicket($user, $saved);

        return response()->json($saved->toFrontend() + [
            'email' => $user->email,
            'emailSent' => $emailSent,
        ], 201);
    }

    /* Envoie le billet à l'e-mail du compte connecté. La place reste vendue si l'envoi échoue. */
    private function sendTicket(User $user, Reservation $reservation): bool
    {
        $mailer = (string) config('mail.default');
        /* Le mailer log écrit le billet dans le journal : la boîte du client ne le reçoit pas. */
        if ($mailer === 'log') {
            try {
                Mail::to($user->email)->send(new TicketBooked($user, $reservation->load('match')));
            } catch (\Throwable $exception) {
                Log::error('Journal du billet impossible.', [
                    'reservation' => $reservation->id,
                    'message' => $exception->getMessage(),
                ]);
            }
            Log::warning('Billet non remis : MAIL_MAILER='.$mailer.' n\'envoie pas vers une boîte mail.', [
                'reservation' => $reservation->id,
                'email' => $user->email,
            ]);

            return false;
        }

        try {
            Mail::to($user->email)->send(new TicketBooked($user, $reservation->load('match')));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Envoi du billet impossible.', [
                'reservation' => $reservation->id,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
