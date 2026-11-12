<?php

namespace App\Models;

use Database\Factories\CompetitionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competition extends Model
{
    /** @use HasFactory<CompetitionFactory> */
    use HasFactory;

    protected $fillable = [
        'nom',
        'date',
        'lieu',
        'poids_barre',
        'poids_collier',
        'statut',
        'athlete_en_cours_id',
        'pause_fin',
        'pause_restant',
        'pause_message',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'pause_fin' => 'datetime',
            'pause_restant' => 'integer',
            'poids_barre' => 'decimal:2',
            'poids_collier' => 'decimal:2',
        ];
    }

    public function weightCategories(): HasMany
    {
        return $this->hasMany(WeightCategory::class);
    }

    public function ageCategories(): HasMany
    {
        return $this->hasMany(AgeCategory::class);
    }

    public function bars(): HasMany
    {
        return $this->hasMany(Bar::class);
    }

    public function passageGroups(): HasMany
    {
        return $this->hasMany(PassageGroup::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    public function athleteEnCours(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_en_cours_id');
    }

    public function isEnPreparation(): bool
    {
        return $this->statut === 'preparation';
    }

    public function isEnCours(): bool
    {
        return $this->statut === 'en_cours';
    }

    public function isTerminee(): bool
    {
        return $this->statut === 'terminee';
    }

    /**
     * Break between groups: "aucune", "en_cours" (counting down), "suspendue"
     * (countdown stopped by the operator) or "depassee" (time is up, the
     * next passage has not started yet).
     */
    public function pauseState(): array
    {
        $remaining = match (true) {
            $this->pause_fin !== null => max(0, (int) ceil(now()->diffInMilliseconds($this->pause_fin, false) / 1000)),
            $this->pause_restant !== null => $this->pause_restant,
            default => null,
        };

        return [
            'statut' => match (true) {
                $this->pause_fin !== null => $remaining > 0 ? 'en_cours' : 'depassee',
                $this->pause_restant !== null => 'suspendue',
                default => 'aucune',
            },
            'fin' => $this->pause_fin?->toIso8601ZuluString('millisecond'),
            'restant' => $remaining,
            'message' => $this->pause_message,
        ];
    }

    public function hasPause(): bool
    {
        return $this->pause_fin !== null || $this->pause_restant !== null;
    }
}
