<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\SportMatch;
use App\Models\User;
use App\Services\TicketDocument;
use App\Support\Gradin;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Billet sport : aperçu, image, et PDF réservé au client connecté. */
class TicketController extends Controller
{
    public function __construct(private TicketDocument $document) {}

    /* GET /api/tickets/{id}/pdf — PDF réservé au propriétaire du billet. */
    public function pdf(Request $request, int $id): Response
    {
        $reservation = $this->owned($request, $id);
        if ($reservation instanceof Response) {
            return $reservation;
        }

        return response($this->document->pdfFor($reservation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$reservation->code.'.pdf"',
        ]);
    }

    /* GET /api/tickets/{id}/image — même dessin que le PDF, pour l'écran du billet. */
    public function image(Request $request, int $id): Response
    {
        $reservation = $this->owned($request, $id);
        if ($reservation instanceof Response) {
            return $reservation;
        }

        return response($this->document->pngFor($reservation), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }

    /* POST /api/tickets/preview — aperçu du billet avant la confirmation. */
    public function preview(Request $request): Response
    {
        $payload = Gradin::body($request);
        $matchId = trim((string) ($payload['matchId'] ?? ''));
        $standId = trim((string) ($payload['standId'] ?? ''));
        $block = trim((string) ($payload['block'] ?? ''));
        $row = trim((string) ($payload['row'] ?? ''));
        $col = trim((string) ($payload['col'] ?? ''));
        if ($matchId === '' || $standId === '' || $block === '' || $row === '' || $col === '') {
            return response()->json(['error' => 'Place incomplète.'], 400);
        }

        $match = SportMatch::query()->where('id', $matchId)->first();
        if (! $match) {
            return response()->json(['error' => 'Match introuvable.'], 404);
        }

        $png = $this->document->previewPng($match, [
            'standId' => $standId,
            'block' => $block,
            'row' => $row,
            'col' => $col,
            'vip' => ! empty($payload['vip']),
        ]);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }

    /* Billet existant, uniquement s'il appartient au client connecté. */
    private function owned(Request $request, int $id): Reservation|Response
    {
        /** @var User $user */
        $user = $request->user();
        $reservation = Reservation::query()->with('match')->where('id', $id)->first();
        if (! $reservation) {
            return response()->json(['error' => 'Billet introuvable.'], 404);
        }
        if ((int) $reservation->user_id !== (int) $user->id) {
            return response()->json(['error' => 'Ce billet ne vous appartient pas.'], 403);
        }

        return $reservation;
    }
}
