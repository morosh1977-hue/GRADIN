<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\SportMatch;
use Barryvdh\DomPDF\Facade\Pdf;

/*
 * Prépare le billet sport : image PNG et PDF téléchargeable.
 * La même image sert à l'écran, au téléchargement et à l'e-mail.
 */
class TicketDocument
{
    public function __construct(private TicketArtwork $artwork) {}

    /* PNG du billet déjà réservé. */
    public function pngFor(Reservation $reservation): string
    {
        return $this->artwork->png($this->payload($reservation));
    }

    /* PDF du billet déjà réservé. */
    public function pdfFor(Reservation $reservation): string
    {
        $png = $this->pngFor($reservation);

        return Pdf::loadView('tickets.pdf', [
            'code' => $reservation->code,
            'ticketImage' => 'data:image/png;base64,'.base64_encode($png),
        ])->setPaper([0, 0, 900, 349])->output();
    }

    /**
     * PNG d'aperçu avant confirmation. Le code reste APERÇU tant que la place n'est pas vendue.
     *
     * @param  array{standId: string, block: string, row: string, col: string, vip?: bool}  $seat
     */
    public function previewPng(SportMatch $match, array $seat): string
    {
        $vip = ! empty($seat['vip']);

        return $this->artwork->png($this->payloadFrom(
            $match,
            (string) $seat['standId'],
            (string) $seat['block'],
            (string) $seat['row'],
            (string) $seat['col'],
            $vip,
            'APERÇU',
        ));
    }

    /** @return array{sport: string, title: string, subtitle: string, match: string, date: string, time: string, place: string, seat: string, row: string, gate: string, code: string, photo: string} */
    public function payload(Reservation $reservation): array
    {
        $reservation->loadMissing('match');

        return $this->payloadFrom(
            $reservation->match,
            (string) $reservation->stand_id,
            (string) $reservation->block,
            (string) $reservation->row_no,
            (string) $reservation->col_no,
            (int) $reservation->vip === 1,
            (string) $reservation->code,
        );
    }

    /**
     * @return array{sport: string, title: string, subtitle: string, match: string, date: string, time: string, place: string, seat: string, row: string, gate: string, code: string, photo: string}
     */
    private function payloadFrom(?SportMatch $match, string $standId, string $block, string $row, string $col, bool $vip, string $code): array
    {
        $sport = strtolower((string) ($match?->sport ?? 'football'));
        [$date, $time] = $this->splitWhen((string) ($match?->when_text ?? ''));
        $gates = [
            'nord' => 'N2',
            'est' => 'E1',
            'sud' => 'S2',
            'ouest' => 'O1',
        ];
        $titles = [
            'football' => ['FOOTBALL', 'MATCH'],
            'basket' => ['BASKETBALL', 'MATCH'],
            'tennis' => ['TENNIS', 'TOURNAMENT'],
            'ufc' => ['UFC', 'FIGHT NIGHT'],
        ];
        [$title, $subtitle] = $titles[$sport] ?? $titles['football'];
        $stand = in_array($standId, ['nord', 'est', 'sud', 'ouest'], true) ? $standId : 'nord';
        $photos = [
            'football' => 'stand',
            'basket' => 'arena',
            'tennis' => 'court',
            'ufc' => 'octagon',
        ];
        $prefix = $photos[$sport] ?? 'stand';

        return [
            'sport' => $sport,
            'title' => $title,
            'subtitle' => $subtitle,
            'match' => trim(($match?->home ?? '—').' — '.($match?->away ?? '—')),
            'date' => $date,
            'time' => $time,
            'place' => (string) ($match?->place ?? '—'),
            'seat' => $vip ? 'LOGE' : strtoupper($block).str_pad($col, 2, '0', STR_PAD_LEFT),
            'row' => $vip ? '—' : str_pad($row, 2, '0', STR_PAD_LEFT),
            'gate' => $vip ? 'VIP' : ($gates[$standId] ?? strtoupper($standId)),
            'code' => $code,
            'photo' => public_path('assets/'.$prefix.'-'.$stand.'.jpg'),
        ];
    }

    /** @return array{0: string, 1: string} */
    private function splitWhen(string $when): array
    {
        $parts = preg_split('/\s*·\s*/', $when, 2) ?: [];
        $date = trim((string) ($parts[0] ?? ''));
        $time = trim((string) ($parts[1] ?? ''));

        return [$date !== '' ? $date : '—', $time];
    }
}
