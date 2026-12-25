<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/* Fabrique un compte client de test (e-mail unique, mot de passe « password »). */
class UserFactory extends Factory
{
    protected $model = User::class;

    /* Le cast hashed du modèle chiffre le mot de passe en clair. */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'password',
            'remember_token' => Str::random(10),
        ];
    }

    /* Variante : l'e-mail n'est pas encore vérifié. */
    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}
