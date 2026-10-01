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
        'statut',
        'athlete_en_cours_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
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
}
