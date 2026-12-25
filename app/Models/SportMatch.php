<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/* Match. seq est la clé interne ; id est l'identifiant public utilisé par le site. */
class SportMatch extends Model
{
    /** @use HasFactory<\Database\Factories\SportMatchFactory> */
    use HasFactory;

    protected $table = 'matches';

    /* Clé interne. L'id public est la colonne texte id. */
    protected $primaryKey = 'seq';

    /* La table n'a pas created_at / updated_at. */
    public $timestamps = false;

    /* Colonnes qu'un contrôleur a le droit d'écrire. */
    protected $fillable = ['id', 'tag', 'home', 'away', 'when_text', 'place', 'sport'];

    /* Billets de ce match. Le lien utilise l'id public, pas seq. */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'match_id', 'id');
    }

    /* Forme JSON attendue par app.js. when_text redevient when. */
    public function toFrontend(): array
    {
        return [
            'id' => $this->id,
            'tag' => $this->tag,
            'home' => $this->home,
            'away' => $this->away,
            'when' => $this->when_text,
            'place' => $this->place,
            'sport' => $this->sport ?? 'football',
        ];
    }
}
