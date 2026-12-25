<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\SportMatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/* Fabrique un billet de test, rattaché à un match. */
class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    /* Place Nord, secteur 01, bloc A, au tarif de départ de 100 DH. */
    public function definition(): array
    {
        return [
            'match_id' => SportMatch::factory(),
            'stand_id' => 'nord',
            'sector' => '01',
            'block' => 'A',
            'row_no' => (string) fake()->numberBetween(1, 8),
            'col_no' => (string) fake()->numberBetween(1, 12),
            'vip' => 0,
            'code' => 'GRD-'.fake()->numberBetween(1000, 9999),
            'created_at' => now('UTC')->format('Y-m-d\TH:i:sP'),
            'price' => 100,
        ];
    }

    /* Le même billet, mais en loge, au tarif VIP. */
    public function vip(): static
    {
        return $this->state(fn () => [
            'vip' => 1,
            'price' => 900,
        ]);
    }
}
