<?php

namespace Tests\Feature;

use App\Mail\TicketBooked;
use App\Models\Reservation;
use App\Models\SportMatch;
use App\Models\User;
use App\Services\GradinSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/* Réservation : e-mail obligatoire, aperçu et image du billet sport. */
class TicketBookingMailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetGradinSchema();
    }

    /* Vide les tables métier puis recrée le schéma de démo. */
    private function resetGradinSchema(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['reservations', 'prices', 'matches', 'users', 'admins'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        GradinSchema::resetReadyFlag();
        GradinSchema::ensure();
    }

    public function test_booking_sends_the_ticket_to_the_connected_client_email(): void
    {
        Mail::fake();

        $register = $this->postJson('/api/auth/register', [
            'name' => 'Salma',
            'email' => 'salma@example.ma',
            'password' => 'motdepasse',
        ])->assertCreated();
        $token = $register->json('token');
        $matchId = SportMatch::query()->where('sport', 'ufc')->value('id');
        $this->assertNotEmpty($matchId);

        $book = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/matches/'.$matchId.'/reservations', [
                'standId' => 'nord',
                'sector' => '1',
                'block' => 'A',
                'row' => '8',
                'col' => '1',
                'vip' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('email', 'salma@example.ma')
            ->assertJsonPath('emailSent', true);

        Mail::assertSent(TicketBooked::class, function (TicketBooked $mail) use ($book) {
            return $mail->hasTo('salma@example.ma')
                && $mail->reservation->code === $book->json('code')
                && count($mail->attachments()) === 1;
        });

        $rendered = (new TicketBooked(
            User::query()->where('email', 'salma@example.ma')->firstOrFail(),
            Reservation::query()->findOrFail($book->json('id')),
        ))->render();
        $this->assertStringContainsString((string) $book->json('code'), $rendered);
        $this->assertStringContainsString('Salma', $rendered);
    }

    public function test_booking_does_not_claim_delivery_when_mailer_only_logs(): void
    {
        config(['mail.default' => 'log']);

        $token = $this->postJson('/api/auth/register', [
            'name' => 'Imane',
            'email' => 'imane@example.ma',
            'password' => 'motdepasse',
        ])->assertCreated()->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/matches/derby/reservations', [
                'standId' => 'sud',
                'sector' => '2',
                'block' => 'C',
                'row' => '4',
                'col' => '6',
                'vip' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('email', 'imane@example.ma')
            ->assertJsonPath('emailSent', false);
    }

    public function test_ticket_preview_and_image_require_the_client(): void
    {
        $this->postJson('/api/tickets/preview', [
            'matchId' => 'derby',
            'standId' => 'nord',
            'block' => 'A',
            'row' => '1',
            'col' => '1',
        ])->assertStatus(401);

        $register = $this->postJson('/api/auth/register', [
            'name' => 'Nabil',
            'email' => 'nabil@example.ma',
            'password' => 'motdepasse',
        ])->assertCreated();
        $token = $register->json('token');

        $preview = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/tickets/preview', [
                'matchId' => 'derby',
                'standId' => 'nord',
                'block' => 'A',
                'row' => '2',
                'col' => '3',
            ])
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $preview->getContent());

        Mail::fake();
        $ticketId = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/matches/derby/reservations', [
                'standId' => 'nord',
                'sector' => '1',
                'block' => 'B',
                'row' => '2',
                'col' => '3',
                'vip' => false,
            ])
            ->assertCreated()
            ->json('id');

        $image = $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/tickets/'.$ticketId.'/image')
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $image->getContent());
    }
}
