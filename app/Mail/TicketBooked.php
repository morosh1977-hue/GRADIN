<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Models\User;
use App\Services\TicketDocument;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/* E-mail obligatoire après la réservation, envoyé à l'adresse du compte connecté. */
class TicketBooked extends Mailable
{
    use SerializesModels;

    public function __construct(
        public User $user,
        public Reservation $reservation,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Votre billet GRADIN '.$this->reservation->code,
        );
    }

    public function content(): Content
    {
        $this->reservation->loadMissing('match');
        $match = $this->reservation->match;

        return new Content(
            markdown: 'mail.ticket-booked',
            with: [
                'name' => $this->user->name,
                'code' => $this->reservation->code,
                'match' => trim(($match?->home ?? '—').' — '.($match?->away ?? '—')),
                'when' => (string) ($match?->when_text ?? '—'),
                'place' => (string) ($match?->place ?? '—'),
                'seat' => strtoupper((string) $this->reservation->block).str_pad((string) $this->reservation->col_no, 2, '0', STR_PAD_LEFT),
                'row' => str_pad((string) $this->reservation->row_no, 2, '0', STR_PAD_LEFT),
                'stand' => (string) $this->reservation->stand_id,
                'sector' => (string) $this->reservation->sector,
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $pdf = app(TicketDocument::class)->pdfFor($this->reservation);

        return [
            Attachment::fromData(fn () => $pdf, $this->reservation->code.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
