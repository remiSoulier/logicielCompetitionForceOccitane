<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace of an attempt granted again by the jury or the chief referee: the
 * cancelled result, the reason and where it is redone.
 */
class Reattempt extends Model
{
    protected $table = 'essais_rejoues';

    public const REASONS = [
        'chargement' => 'Barre mal chargée',
        'pareur' => 'Erreur de pareur ou de chargeur',
        'materiel' => 'Incident matériel',
        'annonce' => "Erreur d'annonce",
        'arbitrage' => "Erreur d'arbitrage (jury)",
    ];

    public const PLACEMENTS = ['fin' => 'À la fin du tour', 'suite' => 'Tout de suite (4 min)'];

    protected $fillable = ['essai_id', 'user_id', 'code_acces_id', 'ancienne_charge', 'ancien_statut', 'nouvelle_charge', 'motif', 'placement'];

    protected function casts(): array
    {
        return ['ancienne_charge' => 'decimal:2', 'nouvelle_charge' => 'decimal:2'];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'essai_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
