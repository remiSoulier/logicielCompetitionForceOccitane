<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One attempt of an IPF competition: lift (squat, bench, deadlift), number
 * (1 to 3) and declared weight. The first attempt of each lift is declared
 * at the weigh-in.
 */
class Attempt extends Model
{
    protected $table = 'essais';

    protected $fillable = [
        'athlete_id',
        'mouvement',
        'numero',
        'charge',
        'changements',
        'statut',
        'annonce_avant',
        'decide_le',
        'decide_par',
        'corrige',
        'rejoue',
        'refait',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'charge' => 'decimal:2',
            'changements' => 'integer',
            'annonce_avant' => 'datetime',
            'decide_le' => 'datetime',
            'corrige' => 'boolean',
        ];
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /** Lights of the referees (tablets). */
    public function decisions(): HasMany
    {
        return $this->hasMany(RefereeDecision::class, 'essai_id');
    }
}
