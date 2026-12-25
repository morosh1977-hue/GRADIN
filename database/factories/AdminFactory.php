<?php

namespace Database\Factories;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;

/* Fabrique un administrateur de test. */
class AdminFactory extends Factory
{
    protected $model = Admin::class;

    public function definition(): array
    {
        return [
            'name' => 'Admin '.fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'Admin1234',
        ];
    }
}
