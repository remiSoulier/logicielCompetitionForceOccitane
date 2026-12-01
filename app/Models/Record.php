<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record of an organiser: level, sex, weight and age category, lift.
 */
class Record extends Model
{
    public const LEVELS = [
        'international' => 'International',
        'national' => 'National',
        'regional' => 'Régional',
    ];

    /** Rank of a level: a record is official in a competition of its level or above. */
    public const RANKS = ['regional' => 1, 'national' => 2, 'international' => 3];

    /** As announced: « Record de France ». */
    public const NAMES = [
        'international' => 'Record international',
        'national' => 'Record de France',
        'regional' => 'Record régional',
    ];

    public const LIFTS = [
        'squat' => 'Squat',
        'bench' => 'Développé couché',
        'deadlift' => 'Soulevé de terre',
        'total' => 'Total',
    ];

    /** An age category under this name counts for every age. */
    public const OPEN = 'Open';

    protected $fillable = [
        'user_id', 'niveau', 'sexe', 'equipement', 'categorie_poids', 'categorie_age', 'mouvement',
        'charge', 'detenteur', 'club', 'date', 'lieu',
    ];

    protected function casts(): array
    {
        return ['charge' => 'decimal:2', 'date' => 'date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** « Record de France » */
    public function levelLabel(): string
    {
        return self::NAMES[$this->niveau] ?? 'Record';
    }

    /** Homologable in this competition (its level or below). */
    public function isOfficialIn(Competition $competition): bool
    {
        return (self::RANKS[$this->niveau] ?? 9) <= (self::RANKS[$competition->niveau_records ?? 'regional'] ?? 1);
    }
}
