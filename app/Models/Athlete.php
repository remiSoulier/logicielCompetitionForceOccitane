<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Athlete extends Model
{
    /** @use HasFactory<\Database\Factories\AthleteFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'competition_category_id',
        'nom',
        'prenom',
        'sexe',
        'date_naissance',
        'poids',
        'club',
        'ordre_passage',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
            'poids' => 'decimal:2',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function competitionCategory(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class);
    }

    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class);
    }

    public function currentPassage(): ?Passage
    {
        return $this->passages()->latest('id')->first();
    }

    public function nomComplet(): string
    {
        return "{$this->prenom} {$this->nom}";
    }

    public function ageAt(Carbon $date): int
    {
        return (int) $this->date_naissance->diffInYears($date);
    }

    public function isForfait(): bool
    {
        return $this->statut === 'forfait';
    }
}
