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
        'numero_tirage',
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
        'hauteur_rack_squat',
        'hauteur_securites_squat',
        'club',
        'equipement',
        'hors_match',
        'hors_match_motif',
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
            'numero_tirage' => 'integer',
            'hors_match' => 'boolean',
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
     * Key of the ranking category (bar × weight × age in max reps, weight ×
     * age in IPF), or null when the athlete is not fully categorised.
     */
    public function categoryKey(): ?string
    {
        if (! $this->weight_category_id || ! $this->age_category_id) {
            return null;
        }

        if (! $this->bar_id && $this->competition->usesBars()) {
            return null;
        }

        return PassageGroupCategory::makeKey($this->bar_id, $this->weight_category_id, $this->age_category_id);
    }

    /**
     * "Senior — Hommes -93 kg", or null when a category is missing.
     */
    public function categoryLabel(): ?string
    {
        if (! $this->ageCategory || ! $this->weightCategory) {
            return null;
        }

        return "{$this->ageCategory->nom} — {$this->weightCategory->displayName()}".($this->isEquipped() ? ' · Équipé' : '');
    }

    /** Reasons of a « hors match » athlete (ticked at the weigh-in). */
    public const OUT_OF_COMPETITION_REASONS = ['nationalite' => 'Nationalité', 'pesee' => 'Pesée', 'autre' => 'Autre'];

    /** Lifts but is not ranked and cannot beat a record. */
    public function isOutOfCompetition(): bool
    {
        return (bool) $this->hors_match;
    }

    /** IPF division: equipped (single-ply) rather than classic (raw). */
    public function isEquipped(): bool
    {
        return $this->equipement === 'equipe';
    }

    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class);
    }

    /** IPF attempts, all lifts. */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /**
     * First attempt declared at the weigh-in for each lift of the
     * competition: lift => charge (null when not declared yet).
     *
     * @return array<string, ?float>
     */
    public function openers(): array
    {
        $first = $this->attempts->where('numero', 1)->keyBy('mouvement');

        return collect($this->competition->lifts())
            ->mapWithKeys(fn (string $lift) => [$lift => $first->has($lift) && $first[$lift]->charge !== null ? (float) $first[$lift]->charge : null])
            ->all();
    }

    /**
     * Rack settings asked at the weigh-in, as field => label. Max reps keeps
     * the original columns for its movement; in IPF they are the bench press
     * ones, and the squat has its own.
     *
     * @return array<string, string>
     */
    public static function rackFields(Competition $competition): array
    {
        // Max reps: one movement, the original columns. No safeties at the
        // squat: only the rack height.
        if (! $competition->isIpf()) {
            if (! $competition->usesRack()) {
                return [];
            }

            return $competition->mouvement === 'squat' ? ['hauteur_rack' => 'Rack'] : ['hauteur_rack' => 'Rack', 'hauteur_securites' => 'Sécurités'];
        }

        $fields = [];

        if (in_array('squat', $competition->lifts(), true)) {
            $fields += ['hauteur_rack_squat' => 'Rack squat'];
        }

        return $fields + ['hauteur_rack' => 'Rack bench', 'hauteur_securites' => 'Sécurités bench'];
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
     * when the movement uses a rack (squat, bench press). In IPF, also the
     * lot number and the first attempt of every lift.
     */
    public function isWeighedIn(): bool
    {
        if ($this->poids === null) {
            return false;
        }

        $competition = $this->competition;

        if ($competition->isIpf() && ($this->numero_tirage === null || in_array(null, $this->openers(), true))) {
            return false;
        }

        return true;
    }

    /** Every rack setting of the competition is given (page Racks). */
    public function hasRackSettings(): bool
    {
        foreach (array_keys(self::rackFields($this->competition)) as $field) {
            if ($this->{$field} === null) {
                return false;
            }
        }

        return true;
    }

    public function isForfait(): bool
    {
        return $this->statut === 'forfait';
    }
}
