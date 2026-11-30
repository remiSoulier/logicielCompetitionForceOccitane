<?php

namespace App\Models;

use App\Services\CategoryService;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'reference_inscription',
        'weight_category_id',
        'weight_category_manual',
        'age_category_id',
        'age_category_manual',
        'bar_id',
        'passage_group_id',
        'nom',
        'prenom',
        'sexe',
        'date_naissance',
        'poids',
        'hauteur_rack',
        'hauteur_securites',
        'club',
        'ordre_passage',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
            'weight_category_manual' => 'boolean',
            'age_category_manual' => 'boolean',
            'poids' => 'decimal:2',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function weightCategory(): BelongsTo
    {
        return $this->belongsTo(WeightCategory::class);
    }

    public function ageCategory(): BelongsTo
    {
        return $this->belongsTo(AgeCategory::class);
    }

    public function bar(): BelongsTo
    {
        return $this->belongsTo(Bar::class);
    }

    /**
     * Group the athlete was assigned to individually. Their effective group
     * comes from PassageOrderService, which falls back to the group of their
     * ranking category.
     */
    public function passageGroup(): BelongsTo
    {
        return $this->belongsTo(PassageGroup::class);
    }

    /**
     * Key of the ranking category (bar × weight × age), or null when the
     * athlete is not fully categorised.
     */
    public function categoryKey(): ?string
    {
        if (! $this->bar_id || ! $this->weight_category_id || ! $this->age_category_id) {
            return null;
        }

        return "{$this->bar_id}-{$this->weight_category_id}-{$this->age_category_id}";
    }

    /**
     * "Senior — Hommes -93 kg", or null when a category is missing.
     */
    public function categoryLabel(): ?string
    {
        if (! $this->ageCategory || ! $this->weightCategory) {
            return null;
        }

        return "{$this->ageCategory->nom} — {$this->weightCategory->displayName()}";
    }

    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class);
    }

    public function currentPassage(): ?Passage
    {
        return $this->passages()->latest('id')->first();
    }

    /**
     * Colour of the sex dot: pink for women, blue for men.
     */
    public function sexeDotClass(): string
    {
        return $this->sexe === 'F' ? 'bg-pink-500' : 'bg-blue-600';
    }

    public function nomComplet(): string
    {
        return "{$this->prenom} {$this->nom}";
    }

    /**
     * Age reached in the competition's calendar year: the age the FFForce
     * categories are based on (see CategoryService::ageInCompetitionYear).
     */
    public function ageInCompetitionYear(Competition $competition): int
    {
        return CategoryService::ageInCompetitionYear($this->date_naissance, $competition);
    }

    /**
     * Weigh-in done: bodyweight recorded, and the rack and safety heights
     * when the movement uses a rack (squat, bench press).
     */
    public function isWeighedIn(): bool
    {
        if ($this->poids === null) {
            return false;
        }

        return ! $this->competition->usesRack()
            || ($this->hauteur_rack !== null && $this->hauteur_securites !== null);
    }

    public function isForfait(): bool
    {
        return $this->statut === 'forfait';
    }
}
