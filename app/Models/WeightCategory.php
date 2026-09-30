<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeightCategory extends Model
{
    /** @use HasFactory<\Database\Factories\WeightCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'sexe',
        'nom',
        'poids_min',
        'poids_max',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'poids_min' => 'decimal:2',
            'poids_max' => 'decimal:2',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function competitionCategories(): HasMany
    {
        return $this->hasMany(CompetitionCategory::class);
    }

    public function sexeLabel(): string
    {
        return $this->sexe === 'F' ? 'Femmes' : 'Hommes';
    }

    /**
     * The name with its sex qualifier, since two categories can share the
     * same weight name across sexes (e.g. "-80 kg" for men and women).
     */
    public function displayName(): string
    {
        return "{$this->nom} ({$this->sexe})";
    }
}
