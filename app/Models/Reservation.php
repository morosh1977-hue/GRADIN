<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/* Billet. Le prix est copié au moment de la vente. */
class Reservation extends Model
{
    /** @use HasFactory<\Database\Factories\ReservationFactory> */
    use HasFactory;

    protected $table = 'reservations';

    /* created_at est un texte UTC, pas une colonne gérée par Eloquent. */
    public $timestamps = false;

    protected $fillable = [
        'match_id', 'user_id', 'stand_id', 'sector', 'block', 'row_no', 'col_no', 'vip', 'code', 'created_at', 'price',
    ];

    /* Match auquel ce billet appartient. */
    public function match(): BelongsTo
    {
        return $this->belongsTo(SportMatch::class, 'match_id', 'id');
    }

    /* Client propriétaire du billet. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /* Forme JSON attendue par app.js. vip redevient un booléen. */
    public function toFrontend(): array
    {
        return [
            'id' => (int) $this->id,
            'matchId' => $this->match_id,
            'userId' => $this->user_id === null ? null : (int) $this->user_id,
            'standId' => $this->stand_id,
            'sector' => $this->sector,
            'block' => $this->block,
            'row' => $this->row_no,
            'col' => $this->col_no,
            'vip' => (int) $this->vip === 1,
            'code' => $this->code,
            'createdAt' => $this->created_at,
            'price' => $this->price === null ? null : (int) $this->price,
        ];
    }
}
