<?php

namespace Database\Factories;

use App\Models\SportMatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/* Fabrique un match de test. Le site réel est rempli par GradinSchema, pas par cette factory. */
class SportMatchFactory extends Factory
{
    protected $model = SportMatch::class;

    /* Valeurs par défaut : un match de football au stade Mohammed V. */
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->slug(2),
            'tag' => 'Botola',
            'home' => fake()->city(),
            'away' => fake()->city(),
            'when_text' => 'Samedi · 20:00',
            'place' => 'Stade Mohammed V · Casablanca',
            'sport' => 'football',
        ];
    }

    /* Variante basket, pour un test qui a besoin d'une autre jauge. */
    public function basket(): static
    {
        return $this->state(fn () => [
            'tag' => 'Nationale 1',
            'place' => 'Salle Ibn Yassine · Rabat',
            'sport' => 'basket',
        ]);
    }
}
