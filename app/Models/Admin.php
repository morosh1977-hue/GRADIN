<?php

namespace App\Models;

use Database\Factories\AdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/*
 * Compte administrateur GRADIN.
 * Gère les matchs, les tarifs et le tableau des ventes.
 */
#[Fillable(['name', 'email', 'password', 'api_token'])]
#[Hidden(['password', 'remember_token', 'api_token'])]
class Admin extends Authenticatable
{
    /** @use HasFactory<AdminFactory> */
    use HasFactory;

    protected $table = 'admins';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /* Nouveau jeton pour les appels API admin. */
    public function issueToken(): string
    {
        $token = Str::random(60);
        $this->forceFill(['api_token' => hash('sha256', $token)])->save();

        return $token;
    }

    /* Forme JSON sans secrets. */
    public function toFrontend(): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => 'admin',
        ];
    }
}
