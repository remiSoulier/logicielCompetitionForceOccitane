<?php

namespace App\Models;

use Database\Factories\WeightCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeightCategory extends Model
{
    /** @use HasFactory<WeightCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'sexe',
        'nom',
        'poids_min',
        'poids_max',
        'age_max',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'poids_min' => 'decimal:2',
            'poids_max' => 'decimal:2',
            'age_max' => 'integer',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    public function sexeLabel(): string
    {
        return $this->sexe === 'F' ? 'Femmes' : 'Hommes';
    }

    /**
     * The name with its sex, since two categories can share the same weight
     * name across sexes: "Femmes -63 kg", "Hommes -83 kg".
     */
    public function displayName(): string
    {
        return "{$this->sexeLabel()} {$this->nom}";
    }

    /**
     * Women first (as on the competition poster), then from the lightest to
     * the heaviest category, the open-ended "+84 kg" last. Written
     * explicitly because MySQL sorts an enum column by declaration order
     * while SQLite sorts it as text.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN sexe = 'F' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN poids_max IS NULL THEN 1 ELSE 0 END')
            ->orderBy('poids_max')
            ->orderBy('poids_min');
    }

    /**
     * Same order as scopeOrdered(), for sorting collections in PHP.
     */
    public function sortKey(): array
    {
        return [
            $this->sexe === 'F' ? 0 : 1,
            $this->poids_max === null ? 1 : 0,
            (float) $this->poids_max,
            (float) $this->poids_min,
        ];
    }
}
